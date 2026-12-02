<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->hasPermission('bookings.view');
    }

    public function view(User $user, Booking $booking): bool
    {
        return $this->viewAny($user) && $user->canAccessLocation((int) $booking->location_id);
    }

    public function update(User $user, Booking $booking): bool
    {
        return $user->is_active
            && $user->hasPermission('bookings.update')
            && $user->canAccessLocation((int) $booking->location_id);
    }
}
