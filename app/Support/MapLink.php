<?php

namespace App\Support;

/**
 * Tashqi havolalar: lokatsiya Yandex Xaritada ochiladi (telefonda ilova, kompyuterda sayt), telefon "tel:" bilan qo'ng'iroq qiladi.
 * Yandex "pt" parametri tartibi: avval uzunlik (lng), keyin kenglik (lat).
 */
final class MapLink
{
    public static function point(float|string|null $lat, float|string|null $lng, int $zoom = 17): ?string
    {
        if ($lat === null || $lng === null || $lat === '' || $lng === '') {
            return null;
        }

        return sprintf('https://yandex.uz/maps/?pt=%1$s,%2$s&z=%3$d&l=map', (float) $lng, (float) $lat, $zoom);
    }

    public static function search(?string $address): ?string
    {
        $address = trim((string) $address);

        return $address === '' ? null : 'https://yandex.uz/maps/?'.http_build_query(['text' => $address]);
    }

    /** "tel:+998..." havolasi yoki null (bo'sh joy, qavs, chiziqchalar olib tashlanadi). */
    public static function tel(?string $phone): ?string
    {
        $clean = preg_replace('/[^\d+]/', '', (string) $phone) ?? '';

        return $clean === '' ? null : 'tel:'.$clean;
    }
}
