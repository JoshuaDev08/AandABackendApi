<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Location;
use App\Services\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function locations(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Location::class);

        return ApiResponse::success(
            $request->user()->accessibleLocations()->orderBy('name')->get(['id', 'name', 'slug'])
        );
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('admin.dashboard.view');

        $validated = $request->validate([
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
        ]);

        $user = $request->user();
        $locationIds = $user->accessibleLocations()->select('id');

        if (isset($validated['location_id'])) {
            abort_unless($user->canAccessLocation((int) $validated['location_id']), 403, 'You cannot access this location.');
            $locationIds = Location::query()->whereKey($validated['location_id'])->select('id');
        }

        $today = Carbon::today()->toDateString();
        $bookingQuery = Booking::query()->whereIn('location_id', $locationIds);

        return ApiResponse::success([
            'as_of' => $today,
            'selected_location_id' => $validated['location_id'] ?? null,
            'locations' => $user->accessibleLocations()->orderBy('name')->get(['id', 'name', 'slug']),
            'metrics' => [
                'pending_bookings' => (clone $bookingQuery)->where('status', BookingStatus::PENDING->value)->count(),
                'arrivals_today' => (clone $bookingQuery)->whereDate('check_in', $today)
                    ->whereIn('status', [BookingStatus::PENDING->value, BookingStatus::CONFIRMED->value])->count(),
                'departures_today' => (clone $bookingQuery)->whereDate('check_out', $today)
                    ->where('status', BookingStatus::CHECKED_IN->value)->count(),
                'in_house' => (clone $bookingQuery)->whereDate('check_in', '<=', $today)
                    ->whereDate('check_out', '>', $today)->where('status', BookingStatus::CHECKED_IN->value)->count(),
            ],
        ]);
    }
}
