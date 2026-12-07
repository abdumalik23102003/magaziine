<?php

namespace App\Http\Controllers\Courier;

use App\Http\Controllers\Controller;
use App\Services\Couriers\CourierDaySummary;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Kuryer Mini App bosh ekrani: bugungi ish, kassaga topshiriladigan summa va hozirgi buyurtma. */
class HomeController extends Controller
{
    public function show(Request $request, CourierDaySummary $summary): View
    {
        return view('courier.home', [
            'summary' => $summary->for($request->attributes->get('courier')),
        ]);
    }
}
