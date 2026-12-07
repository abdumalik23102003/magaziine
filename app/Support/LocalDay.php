<?php

namespace App\Support;

use App\Models\Apartment;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * "Bugun", "hafta" va sana oralig'i: do'kon vaqt mintaqasida (Toshkent) hisoblanadi,
 * lekin bazaga so'rov uchun ilova vaqt mintaqasiga (config app.timezone, odatda UTC) o'giriladi.
 */
final class LocalDay
{
    /** Do'kon vaqt mintaqasi: config courier.timezone, bo'lmasa support.hours.timezone, bo'lmasa Toshkent. */
    public static function timezone(): string
    {
        return (string) config('courier.timezone', config('support.hours.timezone', 'Asia/Tashkent'));
    }

    /** @var array<int, string> */
    private static array $apartmentZones = [];

    /**
     * Punktning vaqt mintaqasi (apartments.timezone). Punkt yo'q, topilmasa yoki noto'g'ri bo'lsa umumiy do'kon mintaqasi.
     */
    public static function timezoneFor(?int $apartmentId): string
    {
        if ($apartmentId === null) {
            return self::timezone();
        }

        $zone = self::$apartmentZones[$apartmentId] ??= (string) Apartment::query()->whereKey($apartmentId)->value('timezone');

        return in_array($zone, timezone_identifiers_list(), true) ? $zone : self::timezone();
    }

    /** Testlar va o'zgarishdan keyin keshni tozalash. */
    public static function forgetApartmentZones(): void
    {
        self::$apartmentZones = [];
    }

    /**
     * Berilgan kunning (bo'sh bo'lsa bugungi) boshi va oxiri.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function range(?CarbonInterface $day = null): array
    {
        $local = ($day === null ? Carbon::now() : Carbon::instance($day))->copy()->timezone(self::timezone());

        return self::bounds($local->copy()->startOfDay(), $local->copy()->endOfDay());
    }

    /**
     * Kun tegishli bo'lgan hafta: dushanbadan yakshanbagacha.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function week(CarbonInterface $day): array
    {
        $local = Carbon::instance($day)->copy()->timezone(self::timezone());

        return self::bounds($local->copy()->startOfWeek(), $local->copy()->endOfWeek());
    }

    /**
     * "YYYY-MM-DD" dan "YYYY-MM-DD" gacha (ikkalasi ham kiradi).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function between(string $from, string $to): array
    {
        $tz = self::timezone();

        return self::bounds(Carbon::parse($from, $tz)->startOfDay(), Carbon::parse($to, $tz)->endOfDay());
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private static function bounds(Carbon $from, Carbon $to): array
    {
        $app = (string) config('app.timezone', 'UTC');

        return [$from->copy()->timezone($app), $to->copy()->timezone($app)];
    }
}
