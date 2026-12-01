<?php

namespace Database\Seeders;

use App\Enums\RoomStatus;
use App\Models\Location;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Seeder;

class RoomTypeSeeder extends Seeder
{
    public function run(): void
    {
        $tagaytay = Location::query()
            ->where('slug', 'tagaytay')
            ->firstOrFail();

        $aurora = $tagaytay->properties()
            ->where('slug', 'casa-aurora')
            ->firstOrFail();

        $roomType = RoomType::updateOrCreate(
            [
                'property_id' => $aurora->id,
                'slug' => 'narra-demo',
            ],
            [
                'name' => 'Narra Garden Room (Demo)',
                'description' => 'Sample room for local availability testing.',
                'max_adults' => 2,
                'max_children' => 1,
                'max_occupancy' => 3,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        foreach (['101', '102', '103'] as $roomNumber) {
            Room::updateOrCreate(
                [
                    'room_type_id' => $roomType->id,
                    'room_number' => $roomNumber,
                ],
                [
                    'status' => RoomStatus::AVAILABLE,
                ]
            );
        }

        $ratePlan = RatePlan::updateOrCreate(
            [
                'room_type_id' => $roomType->id,
                'code' => 'DEMO',
            ],
            [
                'name' => 'Demo Flexible Rate',
                'priority' => 10,
                'min_nights' => 1,
                'is_active' => true,
            ]
        );

        $ratePlan->rates()->updateOrCreate(
            [
                'start_date' => null,
                'end_date' => null,
            ],
            [
                'amount' => '3500.00',
                'days_of_week' => null,
                'is_active' => true,
            ]
        );
    }
}
