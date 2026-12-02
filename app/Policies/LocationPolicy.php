<?php

namespace App\Policies;

use App\Models\Location;
use App\Models\User;

class LocationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->hasPermission('locations.view');
    }

    public function view(User $user, Location $location): bool
    {
        return $user->is_active
            && $user->hasPermission('locations.view')
            && $user->canAccessLocation((int) $location->id);
    }
}
