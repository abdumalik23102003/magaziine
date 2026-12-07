<?php

namespace App\Http\Controllers\Courier;

use App\Http\Controllers\Controller;
use App\Services\Couriers\CourierCustody;
use App\Services\Couriers\CourierDaySummary;
use App\Services\Couriers\CourierLedger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Kuryer hisobi (Mini App): ikki bo'lim. Naqd pul: kassaga topshirish kerak (qo'lda + yetkazilmagan buyurtmalarda).
 * Ish haqi: to'lanadigan qoldiq, bugungi daromad, yopilishi kutilayotgan buyurtmalar. Ostida oxirgi yozuvlar.
 */
class AccountController extends Controller
{
    public function show(Request $request, CourierLedger $ledger, CourierDaySummary $days, CourierCustody $custody): View
    {
        $courier = $request->attributes->get('courier');
        $summary = $days->for($courier);

        return view('courier.account', [
            'debt' => $summary['to_hand_over'],
            'inHand' => $summary['in_hand'],
            'inTransit' => $summary['in_transit'],
            'balance' => $summary['earnings_balance'],
            'today' => $summary['earned_today'],
            'pending' => $custody->holdings([$courier])[$courier->id]['pending'] ?? '0',
            'history' => $ledger->history($courier, 30),
        ]);
    }
}
