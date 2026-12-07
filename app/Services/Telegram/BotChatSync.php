<?php

namespace App\Services\Telegram;

use App\Models\User;
use App\Support\BotMode;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Foydalanuvchining shaxsiy chati uchun rejimga mos buyruqlar ro'yxati va pastdagi menyu tugmasi.
 * Kuryer: kuryer buyruqlari va tugma kuryer ilovasiga olib boradi. Boshqalar: umumiy ro'yxat va do'kon ilovasi.
 * Xato bo'lsa jarayon to'xtamaydi (faqat log).
 */
class BotChatSync
{
    /** Umumiy buyruqlar (TelegramBotCommand::COMMANDS bilan bir xil). */
    private const BASE_COMMANDS = ['start', 'catalog', 'search', 'cart', 'favorites', 'orders', 'profile', 'settings', 'support', 'punkt', 'website', 'help', 'cancel'];

    public function __construct(
        private BotApi $api,
        private TelegramUrls $urls,
        private TelegramNotifier $notifier,
    ) {}

    public function apply(User $user): void
    {
        if ($user->telegram_id === null || ! $this->api->canSend()) {
            return;
        }

        $chat = (int) $user->telegram_id;
        $locale = $this->notifier->locale($user);
        $isCourier = $user->isCourier();
        $courierMode = BotMode::for($user) === BotMode::COURIER;

        $this->safely(fn () => $this->commands($chat, $locale, $isCourier));
        $this->safely(fn () => $this->menuButton($chat, $locale, $courierMode));
    }

    private function commands(int $chat, string $locale, bool $isCourier): void
    {
        $scope = ['type' => 'chat', 'chat_id' => $chat];

        if (! $isCourier) {
            // Chatga xos ro'yxat olib tashlanadi: umumiy ro'yxat (kuryer buyruqlarisiz) ko'rinadi.
            $this->api->call('deleteMyCommands', ['scope' => $scope]);

            return;
        }

        $keys = array_merge(['start', 'courier', 'customer', 'mode'], array_slice(self::BASE_COMMANDS, 1));

        $this->api->call('setMyCommands', [
            'commands' => array_map(fn (string $key): array => [
                'command' => $key,
                'description' => (string) __('bot.commands.'.$key, [], $locale),
            ], $keys),
            'scope' => $scope,
        ]);
    }

    private function menuButton(int $chat, string $locale, bool $courierMode): void
    {
        $url = $courierMode ? $this->urls->courierApp() : $this->urls->app();

        // Telegram web_app tugmasi faqat HTTPS manzilni qabul qiladi (lokalda ngrok kerak).
        if (! $this->urls->isPublic($url)) {
            return;
        }

        $this->api->call('setChatMenuButton', [
            'chat_id' => $chat,
            'menu_button' => [
                'type' => 'web_app',
                'text' => $courierMode ? (string) __('bot.menu.courier_button', [], $locale) : (string) config('telegram.menu_button_text'),
                'web_app' => ['url' => $url],
            ],
        ]);
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            Log::warning('Bot chat sync failed: '.$e::class);
        }
    }
}
