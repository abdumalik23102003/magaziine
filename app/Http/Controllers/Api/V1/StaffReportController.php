<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Reporting\SalesAnalytics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Hisobotlar: bugungi ko'rsatkichlar, kunlik sotuv, holatlar, soatlar, top tovarlar, kuryerlar samaradorligi. */
class StaffReportController extends ApiController
{
    public function sales(Request $request, SalesAnalytics $analytics): JsonResponse
    {
        $data = $request->validate([
            'period' => ['nullable', 'integer', 'in:'.implode(',', SalesAnalytics::PERIODS)],
            'apartment_id' => ['nullable', 'integer', 'exists:apartments,id'],
        ]);
        $days = (int) ($data['period'] ?? 30);
        $apartment = isset($data['apartment_id']) ? (int) $data['apartment_id'] : null;

        return $this->respond([
            'period_days' => $days,
            'today' => $analytics->kpis($apartment),
            'daily' => $analytics->dailySales($days, $apartment),
            'orders_by_status' => $analytics->ordersByStatus($days, $apartment),
            'hourly_load' => $analytics->hourlyLoad($days, $apartment),
            'top_products' => $analytics->topProducts($days, $apartment),
            'courier_performance' => $analytics->courierPerformance($days, $apartment),
            'currency' => 'UZS',
        ]);
    }
}
