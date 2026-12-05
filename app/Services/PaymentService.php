<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentProvider;
use App\Enums\PaymentRecordStatus;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentProof;
use App\Models\PaymentWebhookEvent;
use App\Models\Refund;
use App\Models\User;
use App\Payments\PaymentGatewayResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(private readonly PaymentGatewayResolver $gateways) {}

    public function summary(Booking $booking): array
    {
        $booking->loadMissing(['payments.refunds']);

        $grossPaid = $booking->payments
            ->where('status', PaymentRecordStatus::PAID)
            ->sum(fn (Payment $payment) => $this->cents((string) $payment->amount));
        $refunded = $booking->payments->sum(fn (Payment $payment) =>
            $payment->refunds->where('status', RefundStatus::SUCCEEDED)->sum(
                fn (Refund $refund) => $this->cents((string) $refund->amount)
            )
        );
        $netPaid = max(0, $grossPaid - $refunded);
        $total = $this->cents((string) $booking->total);
        $status = match (true) {
            $grossPaid === 0 => PaymentStatus::UNPAID,
            $netPaid === 0 && $refunded > 0 => PaymentStatus::REFUNDED,
            $refunded > 0 => PaymentStatus::PARTIALLY_REFUNDED,
            $netPaid >= $total => PaymentStatus::PAID,
            default => PaymentStatus::PARTIALLY_PAID,
        };

        return [
            'currency' => $booking->currency,
            'total' => $this->money($total),
            'paid' => $this->money($grossPaid),
            'refunded' => $this->money($refunded),
            'net_paid' => $this->money($netPaid),
            'balance_due' => $this->money(max(0, $total - $netPaid)),
            'payment_status' => $status->value,
        ];
    }

    public function createPayment(Booking $booking, string $provider, string $method, string $amountType): array
    {
        $this->assertProviderMethod($provider, $method);
        $depositPercent = (int) config('payments.deposit_percent', 50);

        if ($amountType === 'deposit' && ($depositPercent < 1 || $depositPercent > 100)) {
            throw ValidationException::withMessages([
                'amount_type' => ['The configured deposit percentage must be between 1 and 100.'],
            ]);
        }

        $payment = DB::transaction(function () use ($booking, $provider, $method, $amountType, $depositPercent): Payment {
            $lockedBooking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $summary = $this->summary($lockedBooking);
            $balance = $this->cents($summary['balance_due']);

            if ($balance < 1) {
                throw ValidationException::withMessages(['payment' => ['This booking has no balance due.']]);
            }

            $activeExists = $lockedBooking->payments()
                ->whereIn('status', [
                    PaymentRecordStatus::PENDING->value,
                    PaymentRecordStatus::PROOF_SUBMITTED->value,
                    PaymentRecordStatus::PROCESSING->value,
                ])->exists();

            if ($activeExists) {
                throw ValidationException::withMessages([
                    'payment' => ['A payment is already awaiting completion or review for this booking.'],
                ]);
            }

            $amount = $amountType === 'deposit'
                ? min($balance, max(0, (int) ceil($this->cents((string) $lockedBooking->total) * $depositPercent / 100) - $this->cents($summary['net_paid'])))
                : $balance;

            if ($amount < 1) {
                throw ValidationException::withMessages(['amount_type' => ['The deposit has already been paid. Choose the remaining balance instead.']]);
            }

            return $lockedBooking->payments()->create([
                'provider' => $provider,
                'method' => $method,
                'status' => $provider === PaymentProvider::PAYMONGO->value
                    ? PaymentRecordStatus::PROCESSING
                    : PaymentRecordStatus::PENDING,
                'amount' => $this->money($amount),
                'currency' => $lockedBooking->currency,
                'reference' => 'AA-PAY-' . strtoupper(Str::random(16)),
            ]);
        });

        if ($provider === PaymentProvider::MANUAL->value) {
            $this->refreshBookingStatus($booking->fresh());
            return ['payment' => $payment->fresh(), 'checkout_url' => null, 'balance' => $this->summary($booking->fresh())];
        }

        try {
            $checkout = $this->gateways->resolve($provider)->createCheckout($payment, $booking);
            $payment->update([
                'provider_session_id' => $checkout['session_id'],
                'metadata' => [
                    ...($payment->metadata ?? []),
                    'checkout_url' => $checkout['checkout_url'],
                ],
            ]);
        } catch (\Throwable $exception) {
            $payment->update(['status' => PaymentRecordStatus::FAILED]);
            throw $exception;
        }

        return [
            'payment' => $payment->fresh(),
            'checkout_url' => $checkout['checkout_url'],
            'balance' => $this->summary($booking->fresh()),
        ];
    }

    public function submitProof(Payment $payment, UploadedFile $file, ?string $externalReference = null): PaymentProof
    {
        if ($payment->provider !== PaymentProvider::MANUAL->value
            || ! in_array($payment->method, [PaymentMethod::GCASH->value, PaymentMethod::BANK_TRANSFER->value], true)
            || ! in_array($payment->status->value, [PaymentRecordStatus::PENDING->value, PaymentRecordStatus::FAILED->value], true)) {
            throw ValidationException::withMessages(['proof' => ['This payment cannot accept proof of payment.']]);
        }

        return DB::transaction(function () use ($payment, $file, $externalReference): PaymentProof {
            $path = $file->store('payment-proofs/' . $payment->id, 'local');

            if (! $path) {
                throw ValidationException::withMessages(['proof' => ['The proof file could not be saved.']]);
            }

            $proof = $payment->proofs()->create([
                'path' => $path,
                'original_name' => basename($file->getClientOriginalName()),
                'mime_type' => (string) $file->getMimeType(),
                'size_bytes' => $file->getSize(),
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);

            $payment->update(['status' => PaymentRecordStatus::PROOF_SUBMITTED]);
            if ($externalReference !== null) {
                $payment->update(['external_reference' => $externalReference]);
            }
            return $proof;
        });
    }

    public function reviewManualPayment(Payment $payment, User $reviewer, string $decision, ?string $note = null): Payment
    {
        if ($payment->provider !== PaymentProvider::MANUAL->value
            || ! in_array($payment->status->value, [PaymentRecordStatus::PENDING->value, PaymentRecordStatus::PROOF_SUBMITTED->value], true)) {
            throw ValidationException::withMessages(['payment' => ['This manual payment is not awaiting review.']]);
        }

        DB::transaction(function () use ($payment, $reviewer, $decision, $note): void {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $approved = $decision === 'approve';
            $locked->update(['status' => $approved ? PaymentRecordStatus::PAID : PaymentRecordStatus::FAILED]);

            $proof = $locked->proofs()->where('status', 'submitted')->latest('id')->first();
            $proof?->update([
                'status' => $approved ? 'approved' : 'rejected',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            $this->refreshBookingStatus($locked->booking()->lockForUpdate()->firstOrFail());
        });

        return $payment->fresh();
    }

    public function createRefund(Payment $payment, User $requester, string $amount, string $reason): Refund
    {
        $refund = DB::transaction(function () use ($payment, $requester, $amount, $reason): Refund {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->status !== PaymentRecordStatus::PAID) {
                throw ValidationException::withMessages(['payment' => ['Only a confirmed payment can be refunded.']]);
            }

            $requested = $this->cents($amount);
            $alreadyReserved = $locked->refunds()->whereIn('status', [
                RefundStatus::PENDING->value,
                RefundStatus::PROCESSING->value,
                RefundStatus::SUCCEEDED->value,
            ])->sum('amount');
            $available = $this->cents((string) $locked->amount) - $this->cents((string) $alreadyReserved);

            if ($requested < 1 || $requested > $available) {
                throw ValidationException::withMessages(['amount' => ['Refund amount exceeds the refundable balance.']]);
            }

            return $locked->refunds()->create([
                'amount' => $this->money($requested),
                'status' => RefundStatus::PENDING,
                'reason' => $reason,
                'requested_by' => $requester->id,
            ]);
        });

        if ($payment->provider === PaymentProvider::PAYMONGO->value) {
            if (! $payment->provider_payment_id) {
                $refund->update(['status' => RefundStatus::FAILED, 'notes' => 'PayMongo payment reference is missing.']);
                throw ValidationException::withMessages(['refund' => ['This payment is not yet refundable through PayMongo.']]);
            }

            try {
                $response = $this->gateways->resolve($payment->provider)->createRefund($payment, $refund);
                $refund->update([
                    'status' => RefundStatus::PROCESSING,
                    'provider_reference' => $response['id'],
                ]);
            } catch (\Throwable $exception) {
                $refund->update(['status' => RefundStatus::FAILED]);
                throw $exception;
            }
        }

        return $refund->fresh();
    }

    public function processWebhook(string $provider, \Illuminate\Http\Request $request): void
    {
        $event = $this->gateways->resolve($provider)->verifyWebhook($request);

        if ($event['id'] === '' || $event['type'] === '') {
            abort(400, 'Invalid payment webhook event.');
        }

        DB::transaction(function () use ($provider, $event): void {
            $receipt = PaymentWebhookEvent::query()->firstOrCreate(
                ['provider' => $provider, 'event_id' => $event['id']],
                [
                    'event_type' => $event['type'],
                    'payload_hash' => hash('sha256', json_encode($event['raw'])),
                    'status' => 'received',
                ],
            );

            if (! $receipt->wasRecentlyCreated || $receipt->status === 'processed') {
                return;
            }

            $resource = $event['resource'];
            $attributes = $resource['attributes'] ?? [];

            if (in_array($event['type'], ['payment.refund.updated', 'payment.refunded'], true)) {
                $refund = Refund::query()
                    ->where('provider_reference', $resource['id'] ?? null)
                    ->lockForUpdate()
                    ->first();
                $gatewayStatus = $attributes['status'] ?? null;

                if ($refund && in_array($gatewayStatus, ['processing', 'succeeded', 'failed'], true)) {
                    $refund->update([
                        'status' => match ($gatewayStatus) {
                            'succeeded' => RefundStatus::SUCCEEDED,
                            'failed' => RefundStatus::FAILED,
                            default => RefundStatus::PROCESSING,
                        },
                        'processed_at' => $gatewayStatus === 'processing' ? null : now(),
                    ]);
                    $this->refreshBookingStatus($refund->payment()->lockForUpdate()->firstOrFail()->booking()->lockForUpdate()->firstOrFail());
                }

                $receipt->update(['status' => 'processed', 'processed_at' => now()]);
                return;
            }

            $paymentReference = $attributes['reference_number']
                ?? data_get($attributes, 'metadata.payment_reference');

            if ($paymentReference) {
                $payment = Payment::query()->where('reference', $paymentReference)->lockForUpdate()->first();

                if ($payment && $event['type'] === 'checkout_session.payment.paid') {
                    if (
                        $payment->provider_session_id
                        && ($resource['id'] ?? null) !== $payment->provider_session_id
                    ) {
                        abort(400, 'PayMongo checkout session does not match this payment.');
                    }

                    $paidAttempt = collect($attributes['payments'] ?? [])
                        ->first(fn (array $attempt) => data_get($attempt, 'attributes.status') === 'paid');
                    $attemptAttributes = $paidAttempt['attributes'] ?? [];

                    if (
                        ! $paidAttempt
                        || (int) ($attemptAttributes['amount'] ?? -1) !== $this->cents((string) $payment->amount)
                        || strtoupper((string) ($attemptAttributes['currency'] ?? '')) !== strtoupper($payment->currency)
                    ) {
                        abort(400, 'PayMongo payment amount or currency does not match the booking payment.');
                    }

                    $payment->update([
                        'status' => PaymentRecordStatus::PAID,
                        'provider_payment_id' => $paidAttempt['id'] ?? null,
                        'metadata' => [
                            ...($payment->metadata ?? []),
                            'payment_method_details' => $attemptAttributes['source']['type'] ?? $payment->method,
                        ],
                    ]);
                    $this->refreshBookingStatus($payment->booking()->lockForUpdate()->firstOrFail());
                }
            }

            $receipt->update(['status' => 'processed', 'processed_at' => now()]);
        });
    }

    public function completeManualRefund(Refund $refund, User $processor, string $decision, ?string $notes = null): Refund
    {
        if ($refund->payment->provider !== PaymentProvider::MANUAL->value || $refund->status !== RefundStatus::PENDING) {
            throw ValidationException::withMessages(['refund' => ['This manual refund is not awaiting processing.']]);
        }

        DB::transaction(function () use ($refund, $processor, $decision, $notes): void {
            $locked = Refund::query()->lockForUpdate()->findOrFail($refund->id);
            $locked->update([
                'status' => $decision === 'complete' ? RefundStatus::SUCCEEDED : RefundStatus::REJECTED,
                'processed_by' => $processor->id,
                'processed_at' => now(),
                'notes' => $notes,
            ]);
            $this->refreshBookingStatus($locked->payment->booking()->lockForUpdate()->firstOrFail());
        });

        return $refund->fresh();
    }

    public function refreshBookingStatus(Booking $booking): void
    {
        $booking->refresh();
        $summary = $this->summary($booking);
        $attributes = ['payment_status' => $summary['payment_status']];

        // Confirm a pending reservation as soon as any payment succeeds,
        // including a partial deposit. Never overwrite later booking states.
        if ($booking->status === BookingStatus::PENDING && (float) $summary['paid'] > 0) {
            $attributes['status'] = BookingStatus::CONFIRMED;
        }

        $booking->update($attributes);
    }

    private function assertProviderMethod(string $provider, string $method): void
    {
        $allowed = match ($provider) {
            PaymentProvider::MANUAL->value => [PaymentMethod::CASH->value, PaymentMethod::GCASH->value, PaymentMethod::BANK_TRANSFER->value],
            PaymentProvider::PAYMONGO->value => [PaymentMethod::CARD->value, PaymentMethod::GCASH->value, PaymentMethod::QRPH->value],
            default => [],
        };

        if (! in_array($method, $allowed, true)) {
            throw ValidationException::withMessages(['method' => ['This payment method is not available for the selected provider.']]);
        }
    }

    private function cents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');
        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function money(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
