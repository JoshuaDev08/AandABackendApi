<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Location;
use App\Models\Room;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use App\Enums\RoomStatus;
use App\Models\RoomType;

class BookingService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly BookingAvailabilityService $availability,
    ) {}

    public function create(array $data): Booking
    {
        $data = Validator::make($data, [
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d'],

            'primary_guest' => ['required', 'array'],
            'primary_guest.first_name' => ['required', 'string', 'max:100'],
            'primary_guest.last_name' => ['required', 'string', 'max:100'],
            'primary_guest.email' => ['nullable', 'email', 'max:255'],
            'primary_guest.phone' => ['nullable', 'string', 'max:30'],

            'additional_guests' => ['sometimes', 'array'],
            'additional_guests.*.first_name' => [
                'required',
                'string',
                'max:100',
            ],
            'additional_guests.*.last_name' => [
                'required',
                'string',
                'max:100',
            ],
            'additional_guests.*.email' => [
                'nullable',
                'email',
                'max:255',
            ],
            'additional_guests.*.phone' => [
                'nullable',
                'string',
                'max:30',
            ],

            'room_type_id' => ['required', 'integer', 'exists:room_types,id'],
            'room_count' => ['required', 'integer', 'min:1', 'max:10'],
            'room_guests' => [
                'required',
                'array',
                'min:1',
                'size:' . ($data['room_count'] ?? 0),
            ],
            'room_guests.*.adults' => ['required', 'integer', 'min:1', 'max:30'],
            'room_guests.*.children' => ['sometimes', 'integer', 'min:0', 'max:30'],

            'special_requests' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        $this->availability->validateDates(
            $data['check_in'],
            $data['check_out']
        );

        return DB::transaction(function () use ($data) {

            $location = Location::query()
                ->whereKey($data['location_id'])
                ->where('is_active', true)
                ->firstOrFail();

            $roomType = RoomType::query()
                ->whereKey($data['room_type_id'])
                ->where('is_active', true)
                ->whereHas('property', fn($query) => $query
                    ->where('location_id', $location->id)
                    ->where('is_active', true))
                ->first();

            if (! $roomType) {
                throw ValidationException::withMessages([
                    'room_type_id' => ['The selected room type is not available at this location.'],
                ]);
            }

            $availableRooms = Room::query()
                ->with('roomType.property')
                ->where('room_type_id', $roomType->id)
                ->where('status', RoomStatus::AVAILABLE->value)
                ->whereDoesntHave('availabilities', fn($query) => $query
                    ->where('start_date', '<', $data['check_out'])
                    ->where('end_date', '>', $data['check_in'])
                    ->whereIn('status', ['reserved', 'occupied', 'blocked', 'maintenance']))
                ->whereDoesntHave('bookingRooms', fn($query) => $query
                    ->whereHas('booking', fn($booking) => $booking
                        ->whereIn('status', BookingStatus::holdingInventory())
                        ->where('check_in', '<', $data['check_out'])
                        ->where('check_out', '>', $data['check_in'])))
                ->orderBy('id')
                ->limit((int) $data['room_count'])
                ->lockForUpdate()
                ->get();

            if ($availableRooms->count() < (int) $data['room_count']) {
                throw ValidationException::withMessages([
                    'room_count' => ['There are not enough rooms available for these dates.'],
                ]);
            }

            $selectedRooms = collect($data['room_guests'])
                ->values()
                ->map(fn(array $guests, int $index) => [
                    'room_id' => $availableRooms[$index]->id,
                    'adults' => (int) $guests['adults'],
                    'children' => (int) ($guests['children'] ?? 0),
                ]);

            $rooms = $availableRooms->keyBy('id');

            $totalAdults = 0;
            $totalChildren = 0;
            $totalCentavos = 0;
            $roomSnapshots = [];

            foreach ($selectedRooms as $item) {
                $room = $rooms->get($item['room_id']);

                if (!$room) {
                    throw ValidationException::withMessages([
                        'rooms' => ['The selected room does not exist.'],
                    ]);
                }

                $roomType = $room->roomType;

                if (!$roomType) {
                    throw ValidationException::withMessages([
                        'rooms' => [
                            "Room {$room->id} has no associated room type.",
                        ],
                    ]);
                }

                $property = $roomType->property;

                if (!$property) {
                    throw ValidationException::withMessages([
                        'rooms' => [
                            "Room type {$roomType->id} has no associated property.",
                        ],
                    ]);
                }

                if (
                    !$roomType->is_active ||
                    !$property->is_active ||
                    (int) $property->location_id !== (int) $location->id
                ) {
                    throw ValidationException::withMessages([
                        'rooms' => [
                            'The selected room does not belong to this resort location.',
                        ],
                    ]);
                }

                $this->availability->assertAvailable(
                    $room,
                    $data['check_in'],
                    $data['check_out']
                );


                $adults = (int) $item['adults'];
                $children = (int) ($item['children'] ?? 0);

                $type = $room->roomType;

                if (
                    $adults < 1
                    || $adults > $type->max_adults
                    || $children < 0
                    || $children > $type->max_children
                    || ($adults + $children) > $type->max_occupancy
                ) {
                    throw ValidationException::withMessages([
                        'rooms' => ['Guest capacity exceeded.'],
                    ]);
                }

                $price = $this->pricing->calculate(
                    $type,
                    $data['check_in'],
                    $data['check_out']
                );

                [$pesos, $centavos] = explode('.', $price['total']);

                $amountCentavos = ((int) $pesos * 100)
                    + (int) $centavos;

                $totalCentavos += $amountCentavos;
                $totalAdults += $adults;
                $totalChildren += $children;

                $roomSnapshots[] = [
                    'room_id' => $room->id,
                    'adults' => $adults,
                    'children' => $children,
                    'subtotal' => $price['total'],
                    'pricing_snapshot' => $price,
                ];
            }

            $primary = Guest::create($data['primary_guest']);

            $additionalGuests = [];

            foreach ($data['additional_guests'] ?? [] as $guestData) {
                $additionalGuests[] = Guest::create($guestData);
            }

            // Randomized reference; the database unique constraint
            // remains the final collision safeguard.
            $reference = 'AA-' . strtoupper(Str::random(16));

            $total = sprintf(
                '%d.%02d',
                intdiv($totalCentavos, 100),
                $totalCentavos % 100
            );

            $booking = Booking::create([
                'location_id' => $location->id,
                'primary_guest_id' => $primary->id,
                'reference' => $reference,
                'check_in' => $data['check_in'],
                'check_out' => $data['check_out'],
                'adults' => $totalAdults,
                'children' => $totalChildren,
                'status' => BookingStatus::PENDING,
                'payment_status' => PaymentStatus::UNPAID,
                'currency' => 'PHP',
                'subtotal' => $total,
                'total' => $total,
                'special_requests' =>
                $data['special_requests'] ?? null,
            ]);

            foreach ($roomSnapshots as $roomData) {
                $booking->bookingRooms()->create($roomData);
            }

            $booking->bookingGuests()->create([
                'guest_id' => $primary->id,
                'is_primary' => true,
            ]);

            foreach ($additionalGuests as $guest) {
                $booking->bookingGuests()->create([
                    'guest_id' => $guest->id,
                    'is_primary' => false,
                ]);
            }

            return $booking->load([
                'location',
                'primaryGuest',
                'bookingRooms.room.roomType',
                'bookingGuests.guest',
            ]);
        });
    }
}
