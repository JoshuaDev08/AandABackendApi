<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            LocationSeeder::class,
            RoomTypeSeeder::class,
            AmenitySeeder::class,
            AttractionSeeder::class,
            AdminAccessSeeder::class,
        ]);
    }
}
