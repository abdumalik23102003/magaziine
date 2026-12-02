<?php

namespace App\Http\Controllers\Courier;

use App\Http\Controllers\Controller;
use App\Services\CourierLedger;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;

/** Kuryer hisobi (Mini App): qarz, ish haqi qoldig'i, bugungi daromad va oxirgi yozuvlar. */
class AccountController extends Controller
{
    public function show(Request $request, CourierLedger $ledger): View
    {
        $courier = $request->attributes->get('courier');

        return view('courier.account', [
            'debt' => $ledger->cashDebt($courier),
            'balance' => $ledger->earningsBalance($courier),
            'today' => $ledger->earnedToday($courier),
            'history' => $ledger->history($courier, 30),
        ]);
    }
}
