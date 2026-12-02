<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;


#[Fillable(['name', 'email', 'password', 'role_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'user_locations')->withTimestamps();
    }

    public function hasPermission(string $permission): bool
    {
                if (! $this->is_active) {
            return false;
        }

if ($this->role?->slug === 'super_admin') {
            return true;
        }

        return $this->role?->permissions()->where('key', $permission)->exists() ?? false;
    }

    public function canAccessLocation(int $locationId): bool
    {
                if (! $this->is_active) {
            return false;
        }

if ($this->role?->slug === 'super_admin') {
            return Location::query()->whereKey($locationId)->where('is_active', true)->exists();
        }

        return $this->locations()
            ->whereKey($locationId)
            ->where('locations.is_active', true)
            ->exists();
    }

    public function accessibleLocations(): \Illuminate\Database\Eloquent\Builder
    {
        $query = Location::query()->where('is_active', true);

        return $this->role?->slug === 'super_admin'
            ? $query
            : $query->whereIn('id', $this->locations()->select('locations.id'));
    }
}
