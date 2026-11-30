<?php

namespace Database\Seeders;

use App\Models\Attraction;
use App\Models\Location;
use Illuminate\Database\Seeder;

class AttractionSeeder extends Seeder
{
    public function run(): void
    {
        $location = Location::query()
            ->where('slug', 'tagaytay')
            ->first();

        if (! $location) {
            $this->command?->warn(
                'Tagaytay location not found. Attraction seeding skipped.'
            );

            return;
        }

        $attractions = [
            [
                'name' => 'Picnic Grove',
                'slug' => 'picnic-grove',
                'address' => 'Tagaytay City',
                'map_url' => 'https://www.google.com/maps/search/?api=1&query=Picnic+Grove+Tagaytay',
                'sort_order' => 1,
            ],
            [
                'name' => "People's Park in the Sky",
                'slug' => 'peoples-park-in-the-sky',
                'address' => 'Tagaytay City',
                'map_url' => 'https://www.google.com/maps/search/?api=1&query=Peoples+Park+in+the+Sky+Tagaytay',
                'sort_order' => 2,
            ],
            [
                'name' => 'Sky Ranch',
                'slug' => 'sky-ranch',
                'address' => 'Tagaytay City',
                'map_url' => 'https://www.google.com/maps/search/?api=1&query=Sky+Ranch+Tagaytay',
                'sort_order' => 3,
            ],
        ];

        foreach ($attractions as $data) {
            Attraction::updateOrCreate(
                [
                    'location_id' => $location->id,
                    'slug' => $data['slug'],
                ],
                [
                    ...$data,
                    'is_active' => true,
                ]
            );
        }
    }
}
