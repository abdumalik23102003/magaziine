<?php

namespace App\Support;

final class GeoMath
{
    /** Ikki nuqta orasidagi to'g'ri chiziq masofasi, metr. */
    public static function haversineM(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $a = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 6371000.0 * 2 * asin(min(1.0, sqrt($a)));
    }
}
