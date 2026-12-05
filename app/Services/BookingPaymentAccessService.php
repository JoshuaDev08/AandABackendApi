<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPaymentAccessCode;
use App\Models\BookingPaymentAccessToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingPaymentAccessService
{
    public function sendCode(Booking $booking): void
    {
        $email = (string) $booking->primaryGuest?->email;

        if ($email === '') {
            throw ValidationException::withMessages([
                'email' => ['This booking does not have an email address for verification.'],
            ]);
        }

        $recent = BookingPaymentAccessCode::query()
            ->where('booking_id', $booking->id)
            ->where('sent_at', '>=', now()->subHour())
            ->count();

        $lastSent = BookingPaymentAccessCode::query()
            ->where('booking_id', $booking->id)
            ->latest('id')
            ->value('sent_at');

        if ($recent >= 5 || ($lastSent && now()->diffInSeconds($lastSent) < 60)) {
            throw ValidationException::withMessages([
                'email' => ['Please wait before requesting another verification code.'],
            ]);
        }

        $code = (string) random_int(100000, 999999);
        BookingPaymentAccessCode::query()->create([
            'booking_id' => $booking->id,
            'email' => $email,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'sent_at' => now(),
            'expires_at' => now()->addMinutes(10),
        ]);

        Mail::raw(
            "Your A&A Garden Suites payment verification code is {$code}. It expires in 10 minutes. If you did not request it, you can ignore this message.",
            function ($message) use ($email): void {
                $message->to($email)->subject('Your booking payment verification code');
            },
        );
    }

    public function verifyCode(Booking $booking, string $code): string
    {
        $token = DB::transaction(function () use ($booking, $code): ?string {
            $challenge = BookingPaymentAccessCode::query()
                ->where('booking_id', $booking->id)
                ->whereNull('verified_at')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $challenge || $challenge->attempts >= 5) {
                throw ValidationException::withMessages([
                    'code' => ['This verification code is invalid or expired. Request a new code.'],
                ]);
            }

            if (! Hash::check($code, $challenge->code_hash)) {
                $challenge->increment('attempts');
                return null;
            }

            $challenge->update(['verified_at' => now()]);
            $booking->paymentAccessTokens()->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $token = Str::random(64);
            $booking->paymentAccessTokens()->create([
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(12),
            ]);

            return $token;
        });

        if (! $token) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is incorrect.'],
            ]);
        }

        return $token;
    }
}
