<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Telegram\Bot\BotKernel;
use App\Services\Telegram\BotApi;
use App\Services\Telegram\TelegramUrls;
use Illuminate\Console\Command;
use Throwable;

final class TelegramBotCommand extends Command
{
    private const COMMANDS = ['start', 'catalog', 'search', 'cart', 'favorites', 'orders', 'profile', 'settings', 'support', 'punkt', 'website', 'help', 'cancel'];

    protected $signature = 'telegram:bot
        {action : set|info|delete|commands|poll}
        {--drop-pending : kutayotgan updatelarni tashlab yuborish}
        {--once : poll bitta so\'rovdan keyin to\'xtaydi}';

    protected $description = 'Telegram bot: webhook, buyruqlar menyusi va lokal polling';

    public function handle(BotApi $api, BotKernel $bot, TelegramUrls $urls): int
    {
        if (! $api->configured()) {
            $this->error('TELEGRAM_BOT_TOKEN .env da yo\'q.');

            return self::FAILURE;
        }

        return match ($this->argument('action')) {
            'set' => $this->set($api, $urls),
            'info' => $this->show($api->call('getWebhookInfo')),
            'delete' => $this->show($api->call('deleteWebhook', ['drop_pending_updates' => (bool) $this->option('drop-pending')])),
            'commands' => $this->describe($api),
            'poll' => $this->poll($api, $bot),
            default => $this->unknown(),
        };
    }

    private function set(BotApi $api, TelegramUrls $urls): int
    {
        $secret = (string) config('telegram_bot.webhook_secret');

        if (preg_match('/^[A-Za-z0-9_-]{1,256}$/', $secret) !== 1) {
            $this->error('TELEGRAM_BOT_WEBHOOK_SECRET noto\'g\'ri/bo\'sh (A-Z a-z 0-9 _ - ; 1..256). Masalan: openssl rand -hex 32');

            return self::FAILURE;
        }

        $url = (string) config('telegram_bot.webhook_url');

        if ($url === '') {
            // TELEGRAM_PUBLIC_URL / TELEGRAM_WEBAPP_URL ochiq HTTPS bo'lsa, shundan olinadi.
            $url = $urls->isPublic($urls->site())
                ? $urls->site().'/telegram/bot/webhook'
                : route('telegram.bot.webhook');
        }

        if (! str_starts_with($url, 'https://')) {
            $this->error("Telegram faqat HTTPS qabul qiladi. Hozirgi URL: {$url}");
            $this->line('Lokalda tunnel (ngrok/cloudflared) ishlating yoki: php artisan telegram:bot poll');

            return self::FAILURE;
        }

        $this->info("Webhook: {$url}");

        $result = $this->show($api->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message', 'edited_message', 'callback_query'],
            'drop_pending_updates' => (bool) $this->option('drop-pending'),
        ]));

        return $result === self::SUCCESS ? $this->describe($api) : $result;
    }

    /** "/" menyusi va Start bosishdan oldingi salomlashuv matni, har bir tilda. */
    private function describe(BotApi $api): int
    {
        $default = (string) config('telegram.default_locale');

        foreach (array_merge([null], (array) config('telegram.locales')) as $locale) {
            $language = $locale === null ? [] : ['language_code' => $locale];
            $use = $locale ?? $default;

            $commands = array_map(fn (string $command): array => [
                'command' => $command,
                'description' => (string) __('bot.commands.'.$command, [], $use),
            ], self::COMMANDS);

            foreach ([
                'setMyCommands' => ['commands' => $commands],
                'setMyDescription' => ['description' => (string) __('bot.description', [], $use)],
            ] as $method => $params) {
                $response = $api->call($method, $params + $language);

                if (($response['ok'] ?? false) !== true) {
                    $this->error("Telegram rad etdi ({$method}): ".($response['description'] ?? 'unknown error'));

                    return self::FAILURE;
                }
            }
        }

        $this->info('Buyruqlar menyusi va salomlashuv matni o\'rnatildi (uz, ru, en).');

        return self::SUCCESS;
    }

    /** Webhooksiz ishlash (lokal ishlab chiqish uchun). */
    private function poll(BotApi $api, BotKernel $bot): int
    {
        // Webhook turgan bo'lsa getUpdates ishlamaydi.
        $deleted = $api->call('deleteWebhook', ['drop_pending_updates' => (bool) $this->option('drop-pending')]);

        if (($deleted['ok'] ?? false) !== true) {
            return $this->show($deleted);
        }

        $this->info('Webhook o\'chirildi. Bot xabarlarni kutyapti (to\'xtatish: Ctrl+C).');
        $offset = 0;
        $once = (bool) $this->option('once');

        do {
            $response = $api->call('getUpdates', [
                'offset' => $offset,
                'timeout' => $once ? 0 : 25,
                'allowed_updates' => ['message', 'edited_message', 'callback_query'],
            ], 35);

            if (($response['ok'] ?? false) !== true) {
                $this->error('getUpdates: '.($response['description'] ?? 'unknown error'));

                if ($once) {
                    return self::FAILURE;
                }

                sleep(3);

                continue;
            }

            foreach ($response['result'] ?? [] as $update) {
                if (! is_array($update) || ! isset($update['update_id'])) {
                    continue;
                }

                $offset = (int) $update['update_id'] + 1;

                try {
                    $bot->handle($update);
                } catch (Throwable $e) {
                    report($e);
                    $this->error('Xato: '.class_basename($e).' (tafsilot storage/logs da)');
                }
            }

            // --once rejimida olingan xabarlar Telegramda "o'qildi" deb belgilanadi.
            if ($once && $offset > 0) {
                $api->call('getUpdates', ['offset' => $offset, 'timeout' => 0, 'limit' => 1]);
            }
        } while (! $once);

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $result */
    private function show(array $result): int
    {
        $this->line((string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return ($result['ok'] ?? false) === true ? self::SUCCESS : self::FAILURE;
    }

    private function unknown(): int
    {
        $this->error('Noma\'lum action. set|info|delete|commands|poll');

        return self::FAILURE;
    }
}
