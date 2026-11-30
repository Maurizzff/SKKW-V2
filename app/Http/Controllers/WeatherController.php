<?php

namespace App\Http\Controllers;

use App\Models\Region;
use App\Services\WeatherService;

class WeatherController extends Controller
{
    public function __construct(protected WeatherService $weather) {}

    public function all()
    {
        $data = Region::all()->map(function (Region $r) {
            return ['region_id' => $r->id, 'name' => $r->name, 'latitude' => $r->latitude, 'longitude' => $r->longitude, 'weather' => $this->weather->forRegion($r)];
        });
        return response()->json(['data' => $data]);
    }

    public function show(Region $region)
    {
        return response()->json(['data' => $this->weather->forRegion($region)]);
    }
}
