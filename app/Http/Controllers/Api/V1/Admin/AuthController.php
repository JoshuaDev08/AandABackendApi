<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, false)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $request->session()->regenerate();
        $user = $request->user()->load(['role.permissions', 'locations']);

        if (! $user->is_active || ! $user->role) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return ApiResponse::error('This account does not have admin access.', 403);
        }

        return ApiResponse::success($this->userData($user), 'Signed in successfully.');
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ApiResponse::success(null, 'Signed out successfully.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['role.permissions']);

        return ApiResponse::success($this->userData($user));
    }

    private function userData(User $user): array
    {
        $locations = $user->accessibleLocations()->get(['id', 'name', 'slug']);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => [
                'name' => $user->role->name,
                'slug' => $user->role->slug,
            ],
            'permissions' => $user->role->permissions->pluck('key')->values(),
            'locations' => $locations,
        ];
    }
}
