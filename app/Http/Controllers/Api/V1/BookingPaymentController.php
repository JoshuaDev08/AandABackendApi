<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\ApiResponse;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BookingPaymentController extends Controller
{
    public function index(Booking $booking, PaymentService $payments): JsonResponse
    {
        $booking->load(['location', 'primaryGuest', 'bookingRooms.room.roomType', 'payments.refunds']);
        return ApiResponse::success([
            'booking' => [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'check_in' => $booking->check_in->format('Y-m-d'),
                'check_out' => $booking->check_out->format('Y-m-d'),
                'guests_count' => ['adults' => $booking->adults, 'children' => $booking->children],
                'status' => $booking->status->value,
                'payment_status' => $booking->payment_status->value,
                'currency' => $booking->currency,
                'subtotal' => $booking->subtotal,
                'total' => $booking->total,
                'primary_guest' => [
                    'first_name' => $booking->primaryGuest->first_name,
                    'last_name' => $booking->primaryGuest->last_name,
                    'email' => $booking->primaryGuest->email,
                ],
                'rooms' => $booking->bookingRooms->map(fn ($item) => [
                    'room_type' => $item->room->roomType->name,
                    'adults' => $item->adults,
                    'children' => $item->children,
                    'subtotal' => $item->subtotal,
                ])->values()->all(),
                'created_at' => $booking->created_at->toISOString(),
                'location' => [
                    'id' => $booking->location->id,
                    'name' => $booking->location->name,
                    'slug' => $booking->location->slug,
                ],
            ],
            'summary' => $payments->summary($booking),
            'payments' => $booking->payments->map(fn (Payment $payment) => $this->paymentData($payment)),
            'paymongo_available' => config('payments.paymongo.mode') === 'test'
                && str_starts_with((string) config('payments.paymongo.secret_key'), 'sk_test_'),
            'deposit_percent' => (int) config('payments.deposit_percent', 50),
        ]);
    }

    public function store(Request $request, Booking $booking, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', 'in:manual,paymongo'],
            'method' => ['required', 'string', 'in:cash,gcash,bank_transfer,card,qrph'],
            'amount_type' => ['sometimes', 'string', 'in:deposit,balance'],
        ]);

        $result = $payments->createPayment(
            $booking,
            $data['provider'],
            $data['method'],
            $data['amount_type'] ?? 'balance',
        );

        return ApiResponse::success([
            'payment' => $this->paymentData($result['payment']),
            'checkout_url' => $result['checkout_url'],
            'balance' => $result['balance'],
        ], 'Payment option created.', 201);
    }

    public function uploadProof(Request $request, Booking $booking, Payment $payment, PaymentService $payments): JsonResponse
    {
        abort_unless($booking->payments()->whereKey($payment->id)->exists(), 404);

        $data = $request->validate([
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'external_reference' => ['nullable', 'string', 'max:120'],
        ]);

        $proof = $payments->submitProof($payment, $data['proof'], $data['external_reference'] ?? null);

        return ApiResponse::success([
            'payment_id' => $payment->id,
            'status' => $payment->fresh()->status->value,
            'proof_status' => $proof->status,
            'submitted_at' => $proof->submitted_at->toISOString(),
        ], 'Proof of payment submitted for review.', 201);
    }

    public function showProof(Request $request, Booking $booking, Payment $payment)
    {
        abort_unless($booking->payments()->whereKey($payment->id)->exists(), 404);
        $proof = $payment->proofs()->latest('id')->firstOrFail();

        return Storage::disk('local')->download($proof->path, $proof->original_name, [
            'Content-Type' => $proof->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function paymentData(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'provider' => $payment->provider,
            'method' => $payment->method,
            'status' => $payment->status->value,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'reference' => $payment->reference,
            'external_reference' => $payment->external_reference,
            'checkout_url' => $payment->provider === 'paymongo'
                && $payment->status->value === 'processing'
                ? ($payment->metadata['checkout_url'] ?? null)
                : null,
            'created_at' => $payment->created_at->toISOString(),
            'proof_status' => $payment->proofs()->latest('id')->value('status'),
            'refunds' => $payment->refunds->map(fn ($refund) => [
                'id' => $refund->id,
                'amount' => $refund->amount,
                'status' => $refund->status->value,
                'reason' => $refund->reason,
            ]),
        ];
    }
}
