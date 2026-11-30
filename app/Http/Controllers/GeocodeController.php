<?php

namespace App\Http\Controllers;

use App\Services\GeocodeService;
use Illuminate\Http\Request;

class GeocodeController extends Controller
{
    public function __construct(protected GeocodeService $geocode) {}

    public function reverse(Request $request)
    {
        $request->validate(['lat' => 'required|numeric', 'lon' => 'required|numeric']);
        $result = $this->geocode->reverse((float) $request->lat, (float) $request->lon);
        return $result ? response()->json(['data' => $result]) : response()->json(['error' => 'Alamat tidak ditemukan.'], 404);
    }
}
