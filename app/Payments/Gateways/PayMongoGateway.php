<?php

namespace App\Payments\Gateways;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Refund;
use App\Payments\Contracts\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PayMongoGateway implements PaymentGateway
{
    public function createCheckout(Payment $payment, Booking $booking): array
    {
        $key = $this->secretKey();
        $frontend = rtrim((string) config('payments.frontend_url'), '/');
        $enabledMethods = config('payments.paymongo.payment_methods', []);

        if (! in_array($payment->method, $enabledMethods, true)) {
            throw ValidationException::withMessages([
                'method' => ['This payment method is not enabled in PayMongo test configuration.'],
            ]);
        }

        $response = Http::withBasicAuth($key, '')
            ->acceptJson()
            ->post(rtrim(config('payments.paymongo.api_url'), '/') . '/v2/checkout_sessions', [
                'data' => [
                    'attributes' => [
                        'line_items' => [[
                            'name' => 'A&A Garden Suites booking ' . $booking->reference,
                            'amount' => $this->toMinorUnits((string) $payment->amount),
                            'currency' => $payment->currency,
                            'quantity' => 1,
                        ]],
                        'payment_method_types' => [$payment->method],
                        'reference_number' => $payment->reference,
                        'success_url' => $frontend . '/booking?payment=return&reference=' . urlencode($booking->reference),
                        'cancel_url' => $frontend . '/booking?payment=cancelled&reference=' . urlencode($booking->reference),
                        'send_email_receipt' => false,
                        'metadata' => [
                            'booking_reference' => $booking->reference,
                            'payment_reference' => $payment->reference,
                            'payment_id' => (string) $payment->id,
                        ],
                    ],
                ],
            ]);

        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'payment' => ['PayMongo could not start checkout. Please try again.'],
            ]);
        }

        $data = $response->json('data', []);
        $attributes = $data['attributes'] ?? [];
        $checkoutUrl = $attributes['checkout_url'] ?? null;

        if (! is_string($checkoutUrl) || ! filter_var($checkoutUrl, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('PayMongo returned an invalid checkout URL.');
        }

        return [
            'session_id' => $data['id'] ?? null,
            'checkout_url' => $checkoutUrl,
            'livemode' => (bool) ($attributes['livemode'] ?? false),
        ];
    }

    public function createRefund(Payment $payment, Refund $refund): array
    {
        $response = Http::withBasicAuth($this->secretKey(), '')
            ->acceptJson()
            ->post(rtrim(config('payments.paymongo.api_url'), '/') . '/v1/refunds', [
                'data' => [
                    'attributes' => [
                        'amount' => $this->toMinorUnits((string) $refund->amount),
                        'payment_id' => $payment->provider_payment_id,
                        'reason' => 'others',
                        'notes' => $refund->reason,
                    ],
                ],
            ]);

        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'refund' => ['PayMongo could not process this refund request.'],
            ]);
        }

        return [
            'id' => $response->json('data.id'),
            'status' => $response->json('data.attributes.status', 'processing'),
        ];
    }

    public function verifyWebhook(Request $request): array
    {
        $secret = (string) config('payments.paymongo.webhook_secret');
        $signatureHeader = (string) $request->header('Paymongo-Signature');
        $parts = collect(explode(',', $signatureHeader))
            ->mapWithKeys(function (string $part): array {
                [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
                return [$key => $value];
            });

        $timestamp = (string) $parts->get('t', '');
        $provided = (string) $parts->get('te', '');
        $rawBody = $request->getContent();

        if ($secret === '' || $timestamp === '' || $provided === '') {
            abort(401, 'Invalid PayMongo webhook signature.');
        }

        if (abs(time() - (int) $timestamp) > 300) {
            abort(401, 'Expired PayMongo webhook signature.');
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);

        if (! hash_equals($expected, $provided)) {
            abort(401, 'Invalid PayMongo webhook signature.');
        }

        $payload = $request->json()->all();
        $event = $payload['data'] ?? [];
        $attributes = $event['attributes'] ?? [];

        if (config('payments.paymongo.mode') === 'test' && ($attributes['livemode'] ?? false)) {
            abort(400, 'Live payment events are disabled in test mode.');
        }

        return [
            'id' => (string) ($event['id'] ?? ''),
            'type' => (string) ($attributes['type'] ?? ''),
            'resource' => $attributes['data'] ?? [],
            'livemode' => (bool) ($attributes['livemode'] ?? false),
            'raw' => $payload,
        ];
    }

    private function secretKey(): string
    {
        $key = (string) config('payments.paymongo.secret_key');

        if (config('payments.paymongo.mode') !== 'test' || ! str_starts_with($key, 'sk_test_')) {
            throw ValidationException::withMessages([
                'payment' => ['PayMongo test credentials are not configured.'],
            ]);
        }

        return $key;
    }

    private function toMinorUnits(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');
        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
