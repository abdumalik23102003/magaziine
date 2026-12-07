<?php

namespace App\Support;

/** Jonli rejim (Reverb) sozlamalarini tekshiradi. Productionga chiqishdan oldin: php artisan live:check --connect */
final class LiveCheck
{
    /** @return list<array{level: string, message: string}> */
    public static function run(bool $production, bool $connect = false): array
    {
        $found = [];
        $add = function (string $level, string $message) use (&$found): void {
            $found[] = ['level' => $level, 'message' => $message];
        };

        if (config('broadcasting.default') !== 'reverb') {
            $add('error', 'BROADCAST_CONNECTION=reverb emas (hozir: '.(string) config('broadcasting.default').').');
        }

        $reverb = (array) config('broadcasting.connections.reverb', []);

        foreach (['app_id' => 'REVERB_APP_ID', 'key' => 'REVERB_APP_KEY', 'secret' => 'REVERB_APP_SECRET'] as $field => $env) {
            if (! filled($reverb[$field] ?? null)) {
                $add('error', $env." bo'sh.");
            }
        }

        if (config('queue.default') === 'sync') {
            $add('warn', "QUEUE_CONNECTION=sync: hodisalar so'rov ichida yuboriladi (sekin). database yoki redis va queue:work tavsiya etiladi.");
        }

        if ($production) {
            foreach (['key' => 'REVERB_APP_KEY', 'secret' => 'REVERB_APP_SECRET'] as $field => $env) {
                if (str_starts_with((string) ($reverb[$field] ?? ''), 'local')) {
                    $add('error', $env." hali lokal qiymat: productionda yangi tasodifiy kalit qo'ying.");
                }
            }

            if (config('live.scheme') !== 'https') {
                $add('error', 'LIVE_WS_SCHEME=https emas: https saytda brauzer faqat wss ga ulanadi.');
            }

            $host = (string) config('live.host');
            if (in_array($host, ['localhost', '127.0.0.1', 'reverb'], true)) {
                $add('error', 'LIVE_WS_HOST="'.$host."\" brauzerdan ko'rinmaydi: bo'sh qoldiring (sayt domeni) yoki ochiq domen yozing.");
            }

            if ((int) config('live.port') !== 443) {
                $add('warn', 'LIVE_WS_PORT='.(int) config('live.port').': proksi orqali 443 tavsiya etiladi.');
            }
        }

        if ($connect) {
            $host = (string) ($reverb['options']['host'] ?? '');
            $port = (int) ($reverb['options']['port'] ?? 0);
            $socket = $host !== '' ? @fsockopen($host, $port, $errno, $error, 2) : false;

            if ($socket === false) {
                $add('warn', "Reverb serveriga ulanib bo'lmadi ($host:$port): reverb:start ishlayaptimi?");
            } else {
                fclose($socket);
            }
        }

        return $found;
    }
}
