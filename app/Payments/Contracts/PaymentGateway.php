<?php

namespace App\Payments\Contracts;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function createCheckout(Payment $payment, Booking $booking): array;

    public function createRefund(Payment $payment, Refund $refund): array;

    public function verifyWebhook(Request $request): array;
}
