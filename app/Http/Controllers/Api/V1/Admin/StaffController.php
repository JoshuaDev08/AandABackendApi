<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Services\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function roles(Request $request): JsonResponse
    {
        $query = Role::query()->with('permissions:id,name,key')->orderBy('name');

        if ($request->user()->role?->slug !== 'super_admin') {
            $query->where('slug', '!=', 'super_admin');
        }

        return ApiResponse::success($query->get(['id', 'name', 'slug']));
    }

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        $query = User::query()
            ->with(['role:id,name,slug', 'locations:id,name,slug'])
            ->whereNotNull('role_id');

        if ($actor->role?->slug !== 'super_admin') {
            $locationIds = $actor->accessibleLocations()->select('locations.id');
            $query->whereHas('locations', fn($locations) => $locations->whereIn('locations.id', $locationIds))
                ->whereDoesntHave('locations', fn($locations) => $locations->whereNotIn(
                    'locations.id',
                    $actor->accessibleLocations()->select('locations.id')
                ));
        }

        $staff = $query->orderBy('name')->paginate(25)->through(
            fn(User $user) => $this->staffData($user, $actor)
        );

        return ApiResponse::success($staff);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'location_ids' => ['required', 'array', 'min:1'],
            'location_ids.*' => ['required', 'integer', 'distinct', 'exists:locations,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $role = Role::query()->findOrFail($data['role_id']);
        $this->ensureAssignableRole($request->user(), $role);
        $this->ensureAllowedLocations($request->user(), $data['location_ids']);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role_id' => $role->id,
            'is_active' => $data['is_active'] ?? true,
        ]);
        $user->locations()->sync($data['location_ids']);

        return ApiResponse::success(
            $this->staffData($user->load(['role:id,name,slug', 'locations:id,name,slug']), $request->user()),
            'Staff account created.',
            201
        );
    }

    public function update(Request $request, User $staff): JsonResponse
    {
        $actor = $request->user();
        $this->ensureCanManageStaff($actor, $staff);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($staff->id)],
            'password' => ['sometimes', 'required', 'string', 'min:12', 'confirmed'],
            'role_id' => ['sometimes', 'required', 'integer', 'exists:roles,id'],
            'location_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'location_ids.*' => ['required', 'integer', 'distinct', 'exists:locations,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($staff->is($actor) && array_key_exists('is_active', $data) && ! filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN)) {
            abort(422, 'You cannot deactivate your own account.');
        }

        if (isset($data['role_id'])) {
            $this->ensureAssignableRole($actor, Role::query()->findOrFail($data['role_id']));
        }

        if (isset($data['location_ids'])) {
            $this->ensureAllowedLocations($actor, $data['location_ids']);
        }

        $staff->fill(collect($data)->except('location_ids')->all())->save();

        if (isset($data['location_ids'])) {
            $staff->locations()->sync($data['location_ids']);
        }

        return ApiResponse::success(
            $this->staffData($staff->load(['role:id,name,slug', 'locations:id,name,slug']), $actor),
            'Staff account updated.'
        );
    }

    private function ensureAssignableRole(User $actor, Role $role): void
    {
        abort_if(
            $role->slug === 'super_admin' && $actor->role?->slug !== 'super_admin',
            403,
            'Only a Super Admin can assign the Super Admin role.'
        );
    }

    private function ensureAllowedLocations(User $actor, array $locationIds): void
    {
        foreach ($locationIds as $locationId) {
            abort_unless(
                Location::query()->whereKey($locationId)->where('is_active', true)->exists()
                    && $actor->canAccessLocation((int) $locationId),
                403,
                'You cannot assign staff to an unassigned location.'
            );
        }
    }

    private function ensureCanManageStaff(User $actor, User $staff): void
    {
        if ($actor->role?->slug === 'super_admin') {
            return;
        }

        abort_if($staff->role?->slug === 'super_admin', 404);
        $assignedLocationIds = $staff->locations()->pluck('locations.id');
        $allowedLocationIds = $actor->accessibleLocations()->pluck('locations.id');

        abort_unless(
            $assignedLocationIds->isNotEmpty()
                && $assignedLocationIds->diff($allowedLocationIds)->isEmpty(),
            404
        );
    }

    private function staffData(User $user, User $actor): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'role' => $user->role ? [
                'id' => $user->role->id,
                'name' => $user->role->name,
                'slug' => $user->role->slug,
            ] : null,
            'locations' => $user->locations->map(fn(Location $location) => [
                'id' => $location->id,
                'name' => $location->name,
                'slug' => $location->slug,
            ])->values(),
        ];
    }
}
