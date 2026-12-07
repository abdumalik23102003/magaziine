<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResolveLocationRequest;
use App\Services\Apartments\LocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function resolve(ResolveLocationRequest $request, LocationService $locations): JsonResponse
    {
        $name = $locations->shortName((float) $request->validated('lat'), (float) $request->validated('lng'));

        if ($name === null) {
            return response()->json(['message' => 'Could not detect your city. Please try again.'], 422);
        }

        $request->session()->put('location', $name);

        return response()->json(['name' => $name]);
    }

    /** Qurilma joylashuvni topa olmaganda: IP bo'yicha taxminiy shahar. */
    public function approximate(Request $request, LocationService $locations): JsonResponse
    {
        $name = $locations->fromIp($request->ip());

        if ($name === null) {
            return response()->json(['message' => 'Could not detect your city. Please try again.'], 422);
        }

        $request->session()->put('location', $name);

        return response()->json(['name' => $name]);
    }
}
