<?php

namespace App\Http\Middleware;

use App\Models\Booking;
use App\Models\BookingPaymentAccessToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBookingPaymentAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $routeBooking = $request->route('booking');
        $booking = $routeBooking instanceof Booking
            ? $routeBooking
            : Booking::query()->where('reference', (string) $routeBooking)->first();

        $bearer = $request->bearerToken();

        if (! $booking || ! $bearer) {
            abort(401, 'Verify the booking email before managing payments.');
        }

        $token = BookingPaymentAccessToken::query()
            ->where('booking_id', $booking->id)
            ->where('token_hash', hash('sha256', $bearer))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $token) {
            abort(401, 'The booking payment access token is invalid or expired.');
        }

        $token->forceFill(['last_used_at' => now()])->save();

        return $next($request);
    }
}
