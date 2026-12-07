<?php

namespace App\Http\Controllers\Courier;

use App\Http\Controllers\Controller;
use App\Services\Couriers\CourierLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Kuryer ilovasi ochiq turganda telefon GPS nuqtasini yuboradi (yo'ldagi buyurtma mijozi kuzatadi). */
class LocationController extends Controller
{
    public function store(Request $request, CourierLocationService $locations): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $locations->record($request->attributes->get('courier'), $data['lat'], $data['lng']);

        return response()->json(['ok' => true]);
    }
}
