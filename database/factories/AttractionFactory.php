<?php

namespace Database\Factories;

use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AttractionFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'location_id' => Location::factory(),
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'description' => fake()->paragraph(),
            'address' => fake()->address(),
            'distance_label' => fake()->randomElement([
                '5 minutes away',
                '10 minutes away',
                '15 minutes away',
            ]),
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
            'map_url' => fake()->url(),
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
