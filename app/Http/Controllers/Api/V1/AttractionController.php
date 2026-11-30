<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttractionResource;
use App\Models\Attraction;
use Illuminate\Http\Request;
use App\Models\Location;

class AttractionController extends Controller
{
    public function index(Request $request)
    {
        $query = Attraction::query()
            ->where('is_active', true)
            ->with('location:id,name,slug')
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($request->filled('location')) {
            $query->whereHas('location', function ($locationQuery) use ($request) {
                $locationQuery->where(
                    'slug',
                    $request->string('location')->toString()
                );
            });
        }

        $attractions = $query->paginate(
            $request->integer('per_page', 12)
        );

        return AttractionResource::collection($attractions);
    }


    public function byLocation(string $location)
    {
        $location = Location::query()
            ->where('slug', $location)
            ->firstOrFail();

        $attractions = $location->attractions()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(12);

        return AttractionResource::collection($attractions);
    }

    public function show(string $location, string $attraction)
    {
        $location = Location::query()
            ->where('slug', $location)
            ->firstOrFail();

        $attraction = $location->attractions()
            ->where('slug', $attraction)
            ->where('is_active', true)
            ->firstOrFail();

        return new AttractionResource($attraction);
    }
}
