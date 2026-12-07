<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Cache;

/** Bot, Mini App va saytning tashqi manzillari. */
class TelegramUrls
{
    public function __construct(private BotApi $api) {}

    /** Saytning internetdan ko'rinadigan manzili (ngrok yoki domen). */
    public function site(): string
    {
        $url = (string) config('telegram.public_url');

        if ($url === '') {
            $webapp = rtrim((string) config('telegram.webapp_url'), '/');
            $url = $webapp !== '' ? (string) preg_replace('#/tma$#', '', $webapp) : (string) config('app.url');
        }

        return rtrim($url, '/');
    }

    /** Mini App manzili, masalan app('orders/5'). */
    public function app(string $path = ''): string
    {
        $base = rtrim((string) config('telegram.webapp_url'), '/');
        $base = $base !== '' ? $base : $this->site().'/tma';

        return $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }

    /** Kuryer Mini App manzili (/tma ostida emas): courierApp('open') -> SAYT/courier/open. */
    public function courierApp(string $path = ''): string
    {
        return $this->site().'/courier'.($path === '' ? '' : '/'.ltrim($path, '/'));
    }

    /** Telegram tugmalari faqat HTTPS manzilni qabul qiladi. */
    public function isPublic(string $url): bool
    {
        return str_starts_with($url, 'https://');
    }

    public function botUsername(): ?string
    {
        $username = ltrim((string) config('telegram.bot_username'), '@');
        if ($username !== '') {
            return $username;
        }

        $cached = Cache::get('telegram.bot_username');
        if (is_string($cached)) {
            return $cached;
        }

        $me = $this->api->call('getMe');
        $username = $me['result']['username'] ?? null;
        if (! is_string($username)) {
            return null;
        }

        Cache::put('telegram.bot_username', $username, now()->addDay());

        return $username;
    }
}
