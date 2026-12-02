<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Booking::class);

        $filters = $request->validate([
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'status' => ['nullable', 'string', 'in:pending,confirmed,checked_in,completed,cancelled'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user();
        $query = Booking::query()
            ->with(['location:id,name,slug', 'primaryGuest:id,first_name,last_name,email,phone', 'bookingRooms.room.roomType'])
            ->whereIn('location_id', $user->accessibleLocations()->select('id'));

        if (isset($filters['location_id'])) {
            abort_unless($user->canAccessLocation((int) $filters['location_id']), 403, 'You cannot access this location.');
            $query->where('location_id', $filters['location_id']);
        }

        $query
            ->when($filters['status'] ?? null, fn($q, $status) => $q->where('status', $status))
            ->when($filters['from'] ?? null, fn($q, $date) => $q->whereDate('check_in', '>=', $date))
            ->when($filters['to'] ?? null, fn($q, $date) => $q->whereDate('check_in', '<=', $date))
            ->orderByDesc('created_at');

        $bookings = $query->paginate($filters['per_page'] ?? 20)->through(fn(Booking $booking) => [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'location' => ['id' => $booking->location->id, 'name' => $booking->location->name],
            'guest' => ['name' => trim($booking->primaryGuest->first_name . ' ' . $booking->primaryGuest->last_name), 'email' => $booking->primaryGuest->email],
            'check_in' => $booking->check_in->format('Y-m-d'),
            'check_out' => $booking->check_out->format('Y-m-d'),
            'rooms' => $booking->bookingRooms->count(),
            'room_types' => $booking->bookingRooms->map(fn($item) => $item->room->roomType->name)->unique()->values(),
            'status' => $booking->status->value,
            'payment_status' => $booking->payment_status->value,
            'total' => $booking->total,
            'currency' => $booking->currency,
        ]);

        return ApiResponse::success($bookings);
    }
}
