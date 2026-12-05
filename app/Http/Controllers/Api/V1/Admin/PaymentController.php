<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentProof;
use App\Models\Refund;
use App\Services\ApiResponse;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PaymentController extends Controller
{
    public function index(Request $request, Booking $booking, PaymentService $payments): JsonResponse
    {
        $this->assertLocationAccess($request, $booking);
        abort_unless($request->user()->hasPermission('payments.view'), 403);

        $booking->load(['payments.proofs', 'payments.refunds']);
        return ApiResponse::success([
            'summary' => $payments->summary($booking),
            'payments' => $booking->payments->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'provider' => $payment->provider,
                'method' => $payment->method,
                'status' => $payment->status->value,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'reference' => $payment->reference,
                'external_reference' => $payment->external_reference,
                'created_at' => $payment->created_at->toISOString(),
                'proofs' => $payment->proofs->map(fn ($proof) => [
                    'id' => $proof->id,
                    'status' => $proof->status,
                    'original_name' => $proof->original_name,
                    'review_note' => $proof->review_note,
                    'submitted_at' => $proof->submitted_at->toISOString(),
                ]),
                'refunds' => $payment->refunds->map(fn ($refund) => [
                    'id' => $refund->id,
                    'amount' => $refund->amount,
                    'status' => $refund->status->value,
                    'reason' => $refund->reason,
                    'notes' => $refund->notes,
                ]),
            ]),
        ]);
    }

    public function review(Request $request, Payment $payment, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'string', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->assertLocationAccess($request, $payment->booking);
        abort_unless($request->user()->hasPermission('payments.review'), 403);

        $updated = $payments->reviewManualPayment(
            $payment,
            $request->user(),
            $data['decision'],
            $data['note'] ?? null,
        );

        return ApiResponse::success([
            'id' => $updated->id,
            'status' => $updated->status->value,
        ], 'Payment review saved.');
    }

    public function proof(Request $request, PaymentProof $proof)
    {
        $this->assertLocationAccess($request, $proof->payment->booking);
        abort_unless($request->user()->hasPermission('payments.view'), 403);

        return Storage::disk('local')->download($proof->path, $proof->original_name, [
            'Content-Type' => $proof->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function refund(Request $request, Payment $payment, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $this->assertLocationAccess($request, $payment->booking);
        abort_unless($request->user()->hasPermission('payments.refund'), 403);

        $refund = $payments->createRefund($payment, $request->user(), $data['amount'], $data['reason']);

        return ApiResponse::success([
            'id' => $refund->id,
            'amount' => $refund->amount,
            'status' => $refund->status->value,
            'reason' => $refund->reason,
        ], 'Refund request recorded.', 201);
    }

    public function processRefund(Request $request, Refund $refund, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'string', 'in:complete,reject'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->assertLocationAccess($request, $refund->payment->booking);
        abort_unless($request->user()->hasPermission('payments.refund'), 403);

        $updated = $payments->completeManualRefund(
            $refund,
            $request->user(),
            $data['decision'],
            $data['notes'] ?? null,
        );

        return ApiResponse::success([
            'id' => $updated->id,
            'status' => $updated->status->value,
        ], 'Refund status saved.');
    }

    private function assertLocationAccess(Request $request, Booking $booking): void
    {
        abort_unless(
            $request->user()->is_active && $request->user()->canAccessLocation((int) $booking->location_id),
            403,
            'You cannot access this location.',
        );
    }
}
