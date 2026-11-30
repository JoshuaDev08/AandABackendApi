<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttractionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'location_id' => $this->location_id,

            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,

            'address' => $this->address,
            'distance_label' => $this->distance_label,

            'latitude' => $this->latitude,
            'longitude' => $this->longitude,

            'map_url' => $this->map_url,

            'sort_order' => $this->sort_order,
        ];
    }
}
