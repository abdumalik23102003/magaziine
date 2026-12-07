<?php

namespace App\Http\Controllers\Courier;

use App\Http\Controllers\Controller;
use App\Services\Couriers\CourierShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function start(Request $request, CourierShiftService $shifts): RedirectResponse
    {
        $shifts->start($request->attributes->get('courier'));

        return back()->with('status', __('courier.shift.started'));
    }

    public function pause(Request $request, CourierShiftService $shifts): RedirectResponse
    {
        $shifts->pause($request->attributes->get('courier'));

        return back()->with('status', __('courier.shift.paused'));
    }

    public function resume(Request $request, CourierShiftService $shifts): RedirectResponse
    {
        $shifts->resume($request->attributes->get('courier'));

        return back()->with('status', __('courier.shift.resumed'));
    }

    public function end(Request $request, CourierShiftService $shifts): RedirectResponse
    {
        $summary = $shifts->end($request->attributes->get('courier'));

        return back()->with('shift_summary', $summary);
    }
}
