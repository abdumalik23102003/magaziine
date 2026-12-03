<?php

namespace App\Services\Routing;

/** Yo'l natijasi: masofa (m), vaqt (soniya), manba (osrm | estimate). */
final class RouteResult
{
    public function __construct(
        public readonly int $distanceM,
        public readonly int $durationS,
        public readonly string $source,
    ) {}

    public function km(): float
    {
        return round($this->distanceM / 1000, 1);
    }

    public function minutes(): int
    {
        return max(1, (int) ceil($this->durationS / 60));
    }
}
