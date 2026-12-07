<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Couriers\CourierLocationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\URL;

/**
 * Mijoz uchun kuryer kuzatuvi: imzolangan havola (Telegram xabaridagi tugma), kirish talab qilinmaydi.
 * Sahifa xaritani chizadi va position() ni har necha soniyada so'raydi.
 */
class TrackOrderController extends Controller
{
    public function show(Order $order, CourierLocationService $locations): View
    {
        $locale = (string) $order->user?->locale;

        if (in_array($locale, (array) config('telegram.locales'), true)) {
            app()->setLocale($locale);
        }

        return view('pages.track-order', [
            'order' => $order,
            'position' => $locations->position($order),
            'positionUrl' => URL::temporarySignedRoute('track.position', now()->addHours(24), ['order' => $order->id], absolute: false),
        ]);
    }

    public function position(Order $order, CourierLocationService $locations): JsonResponse
    {
        return response()->json($locations->position($order));
    }
}
