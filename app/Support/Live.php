<?php

namespace App\Support;

/** Jonli yangilanish (Reverb) sozlamalari: sahifalar shu orqali brauzerga ulanish ma'lumotini oladi. */
final class Live
{
    /** Jonli rejim yoqilganmi (kalit bor va Reverb tanlangan). Yoqilmasa sahifalar eski poll bilan ishlaydi. */
    public static function enabled(): bool
    {
        $flag = config('live.enabled');
        $on = $flag === null ? config('broadcasting.default') === 'reverb' : (bool) $flag;

        return $on && filled(config('live.key'));
    }

    /** window.MAG_LIVE uchun (public/js/live.js o'qiydi). @return array<string, mixed> */
    public static function clientConfig(): array
    {
        return [
            'key' => (string) config('live.key'),
            'host' => config('live.host') ?: null,
            'port' => (int) config('live.port'),
            'scheme' => config('live.scheme') === 'https' ? 'wss' : 'ws',
            'authEndpoint' => '/broadcasting/auth',
            'csrf' => csrf_token(),
        ];
    }
}
