<?php

use App\Models\Attraction;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('returns active attractions for a location', function () {
    $slug = 'tagaytay-' . Str::uuid();

    $location = Location::factory()->create([
        'slug' => $slug,
    ]);

    $attraction = Attraction::factory()->create([
        'location_id' => $location->id,
        'name' => 'Picnic Grove',
        'slug' => 'picnic-grove',
        'is_active' => true,
    ]);

    Attraction::factory()->create([
        'location_id' => $location->id,
        'name' => 'Hidden Attraction',
        'slug' => 'hidden-attraction',
        'is_active' => false,
    ]);

    $this->getJson("/api/v1/locations/{$slug}/attractions")
        ->assertOk()
        ->assertJsonPath('data.0.id', $attraction->id)
        ->assertJsonMissing([
            'slug' => 'hidden-attraction',
        ]);
});

it('returns 404 when the location does not exist', function () {
    $this->getJson('/api/v1/locations/unknown-location/attractions')
        ->assertNotFound();
});

it('does not expose an attraction through the wrong location', function () {
    $locationA = Location::factory()->create([
        'slug' => 'tagaytay-' . Str::uuid(),
    ]);

    $locationB = Location::factory()->create([
        'slug' => 'another-location-' . Str::uuid(),
    ]);

    Attraction::factory()->create([
        'location_id' => $locationA->id,
        'slug' => 'picnic-grove',
        'is_active' => true,
    ]);

    $this->getJson(
        "/api/v1/locations/{$locationB->slug}/attractions/picnic-grove"
    )->assertNotFound();
});
