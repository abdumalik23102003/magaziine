<?php

namespace App\Services\Telegram\Bot;

use App\Models\TelegramSession;
use App\Models\User;
use App\Services\Telegram\BotApi;
use App\Services\Telegram\TelegramUrls;
use App\Support\BotMode;

/** Bitta update davomidagi holat va javob yuborish yordamchilari. */
class BotContext
{
    private bool $answered = false;

    public function __construct(
        public BotApi $api,
        public TelegramUrls $urls,
        public User $user,
        public int $chatId,
        public ?int $messageId = null,
        public ?string $callbackId = null,
        private bool $editable = false,
        /** Shu Telegram ulangan faol xodim (bo'lmasa null): xodim menyusi faqat shu uchun. */
        public ?User $staff = null,
    ) {}

    /** @param  array<string, mixed>  $replace */
    /** Joriy foydalanuvchining bot rejimi. */
    public function mode(): string
    {
        return BotMode::for($this->user);
    }

    public function t(string $key, array $replace = []): string
    {
        return (string) __('bot.'.$key, $replace);
    }

    /** @return array<string, mixed> */
    public function state(): array
    {
        return TelegramSession::query()->where('user_id', $this->user->id)->first()?->state ?? [];
    }

    /** @param  array<string, mixed>  $state */
    public function setState(array $state): void
    {
        TelegramSession::query()->updateOrCreate(['user_id' => $this->user->id], ['state' => $state]);
    }

    public function clearState(): void
    {
        TelegramSession::query()->where('user_id', $this->user->id)->delete();
    }

    /**
     * Ichki tugmali ekran: tugma bosilgan bo'lsa o'sha xabar yangilanadi, aks holda yangi xabar.
     *
     * @param  array<int, array<int, array<string, mixed>>>  $rows
     */
    public function show(string $text, array $rows = []): void
    {
        $markup = $rows === [] ? [] : ['inline_keyboard' => $rows];

        if ($this->editable && $this->messageId !== null) {
            $result = $this->api->editMessageText($this->chatId, $this->messageId, $text, $markup);
            if (($result['ok'] ?? false) || str_contains((string) ($result['description'] ?? ''), 'message is not modified')) {
                return;
            }
        }

        $this->api->sendMessage($this->chatId, $text, $markup);
    }

    /** @param  array<string, mixed>  $markup */
    public function send(string $text, array $markup = []): void
    {
        $this->api->sendMessage($this->chatId, $text, $markup);
    }

    /** @param  array<int, array<int, array<string, mixed>>>  $rows */
    public function photo(string $contents, string $filename, string $caption, array $rows): bool
    {
        return (bool) ($this->api->sendPhoto($this->chatId, $contents, $filename, $caption, ['inline_keyboard' => $rows])['ok'] ?? false);
    }

    /** @param  array<int, array<int, array<string, mixed>>>  $rows */
    public function updateButtons(array $rows): void
    {
        if ($this->messageId !== null && $this->callbackId !== null) {
            $this->api->call('editMessageReplyMarkup', [
                'chat_id' => $this->chatId,
                'message_id' => $this->messageId,
                'reply_markup' => ['inline_keyboard' => $rows],
            ]);
        }
    }

    /** Qisqa javob: tugma bosilganda tepada chiqadi, matnga javoban oddiy xabar. */
    public function toast(string $text, bool $alert = false): void
    {
        if ($this->callbackId !== null && ! $this->answered) {
            $this->answered = true;
            $this->api->answerCallback($this->callbackId, $text, $alert);

            return;
        }

        $this->send(e($text));
    }

    /** Telegram tugmadagi "soat" belgisini olib tashlash uchun har callback javobsiz qolmasin. */
    public function finish(): void
    {
        if ($this->callbackId !== null && ! $this->answered) {
            $this->answered = true;
            $this->api->answerCallback($this->callbackId);
        }
    }

    /** @return array<string, string> */
    public function button(string $text, string $data): array
    {
        return ['text' => $text, 'callback_data' => $data];
    }

    /** Mini App tugmasi (faqat HTTPS manzil bo'lsa). @return array<int, array<string, mixed>> */
    public function appRow(string $path = '', ?string $label = null): array
    {
        $url = $this->urls->app($path);

        return $this->urls->isPublic($url)
            ? [['text' => $label ?? $this->t('open_app'), 'web_app' => ['url' => $url]]]
            : [];
    }

    public function courierAppRow(string $path = '', ?string $label = null): array
    {
        $url = $this->urls->courierApp($path);

        return $this->urls->isPublic($url)
            ? [['text' => $label ?? $this->t('menu.courier_app'), 'web_app' => ['url' => $url]]]
            : [];
    }

    /** Pastdagi doimiy menyu. @return array<string, mixed> */
    public function mainKeyboard(): array
    {
        $rows = [];

        if ($this->mode() === BotMode::COURIER) {
            $rows[] = [['text' => $this->t('menu.courier_shift')]];
            $rows[] = [['text' => $this->t('menu.courier_app')]];
            $rows[] = [['text' => $this->t('menu.to_customer')]];
        } else {
            foreach ([['catalog', 'search'], ['cart', 'favorites'], ['orders', 'support'], ['profile', 'settings']] as $pair) {
                $rows[] = array_map(fn (string $key): array => ['text' => $this->t('menu.'.$key)], $pair);
            }
        }

        return ['keyboard' => $rows, 'resize_keyboard' => true, 'is_persistent' => true];
    }

    /**
     * Vaqtinchalik klaviatura (telefon, joylashuv so'rash).
     *
     * @param  array<int, array<int, array<string, mixed>>>  $rows
     * @return array<string, mixed>
     */
    public function replyKeyboard(array $rows): array
    {
        $rows[] = [['text' => $this->t('cancel')]];

        return ['keyboard' => $rows, 'resize_keyboard' => true, 'one_time_keyboard' => true];
    }
}
