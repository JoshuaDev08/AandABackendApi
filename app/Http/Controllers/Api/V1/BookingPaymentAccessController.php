<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\ApiResponse;
use App\Services\BookingPaymentAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingPaymentAccessController extends Controller
{
    public function sendCode(Booking $booking, BookingPaymentAccessService $access): JsonResponse
    {
        $access->sendCode($booking);
        return ApiResponse::success(null, 'A verification code has been sent to the email on this booking.');
    }

    public function verifyCode(Request $request, Booking $booking, BookingPaymentAccessService $access): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        return ApiResponse::success([
            'access_token' => $access->verifyCode($booking, $data['code']),
            'expires_in' => 43200,
        ], 'Booking payment access verified.');
    }
}
