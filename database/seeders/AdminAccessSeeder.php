<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminAccessSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'admin.dashboard.view' => 'View admin dashboard',
            'bookings.view' => 'View bookings',
            'bookings.update' => 'Update bookings',
            'locations.view' => 'View assigned locations',
            'payments.view' => 'View payment records',
            'payments.review' => 'Review manual payment submissions',
            'payments.refund' => 'Create and process refunds',
            'users.manage' => 'Manage staff accounts',
            'content.manage' => 'Manage resort content',
            'events.manage' => 'Manage events',
            'manage-media' => 'Manage location media',
        ];

        $permissionIds = collect($permissions)->mapWithKeys(function (string $name, string $key) {
            return [$key => Permission::query()->updateOrCreate(['key' => $key], ['name' => $name])->id];
        });

        $rolePermissions = [
            'super_admin' => array_keys($permissions),
            'admin' => array_keys($permissions),
            'reservation' => ['admin.dashboard.view', 'bookings.view', 'bookings.update', 'locations.view', 'payments.view', 'payments.review'],
            'front_desk' => ['admin.dashboard.view', 'bookings.view', 'bookings.update', 'locations.view', 'payments.view', 'payments.review'],
            'accounting' => ['admin.dashboard.view', 'bookings.view', 'payments.view', 'payments.refund', 'locations.view'],
            'content_manager' => ['admin.dashboard.view', 'locations.view', 'content.manage', 'manage-media'],
            'event_manager' => ['admin.dashboard.view', 'locations.view', 'events.manage'],
        ];

        foreach ($rolePermissions as $slug => $keys) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => str($slug)->replace('_', ' ')->title()->toString()],
            );
            $role->permissions()->sync(collect($keys)->map(fn(string $key) => $permissionIds[$key])->all());
        }

        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if ($email && $password) {
            $superAdmin = Role::query()->where('slug', 'super_admin')->firstOrFail();
            $user = User::query()->updateOrCreate(
                ['email' => $email],
                [
                    'name' => env('ADMIN_NAME', 'Super Admin'),
                    'password' => $password,
                    'role_id' => $superAdmin->id,
                    'is_active' => true,
                ],
            );

            $user->locations()->sync(Location::query()->where('is_active', true)->pluck('id'));
        }
    }
}
