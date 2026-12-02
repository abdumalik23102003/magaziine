<?php

namespace App\Services\Telegram;

use App\Models\QaMessage;
use App\Support\Qa;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Telegram Bot API mijozi. Xatolik tashlamaydi: javob har doim ['ok' => bool, ...] ko'rinishida.
 * Token URL ichida bo'lgani uchun URL hech qachon logga yozilmaydi.
 */
class BotApi
{
    private const BASE = 'https://api.telegram.org';

    public function configured(): bool
    {
        return $this->token() !== '';
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function call(string $method, array $params = [], int $timeout = 10): array
    {
        if ($this->fake()) {
            return $this->fakeCall($method, $params);
        }

        if (! $this->configured()) {
            return ['ok' => false, 'description' => 'TELEGRAM_BOT_TOKEN is not set.'];
        }

        try {
            $response = Http::connectTimeout(5)->timeout($timeout)->post($this->url($method), $params);
        } catch (ConnectionException) {
            Log::warning("Telegram {$method}: connection failed.");

            return ['ok' => false, 'description' => 'connection failed'];
        }

        return $this->result($method, $response->json(), $response->status());
    }

    /** @param  array<string, mixed>  $markup */
    public function sendMessage(int|string $chatId, string $text, array $markup = []): array
    {
        return $this->call('sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ] + ($markup === [] ? [] : ['reply_markup' => $markup]));
    }

    /** @param  array<string, mixed>  $markup */
    public function editMessageText(int|string $chatId, int $messageId, string $text, array $markup = []): array
    {
        return $this->call('editMessageText', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ] + ($markup === [] ? [] : ['reply_markup' => $markup]));
    }

    public function answerCallback(string $callbackId, ?string $text = null, bool $alert = false): array
    {
        return $this->call('answerCallbackQuery', array_filter([
            'callback_query_id' => $callbackId,
            'text' => $text,
            'show_alert' => $alert,
        ], fn ($value) => $value !== null && $value !== false));
    }

    /**
     * Rasm fayl sifatida yuklanadi: lokal (localhost) manzildagi rasmni Telegram o'zi ocholmaydi.
     *
     * @param  array<string, mixed>  $markup
     */
    public function sendPhoto(int|string $chatId, string $contents, string $filename, string $caption, array $markup = []): array
    {
        if ($this->fake()) {
            return $this->fakeCall('sendPhoto', [
                'chat_id' => $chatId,
                'caption' => '[rasm: '.$filename.'] '.$caption,
            ] + ($markup === [] ? [] : ['reply_markup' => $markup]));
        }

        if (! $this->configured()) {
            return ['ok' => false, 'description' => 'TELEGRAM_BOT_TOKEN is not set.'];
        }

        $fields = ['chat_id' => (string) $chatId, 'caption' => $caption, 'parse_mode' => 'HTML'];
        if ($markup !== []) {
            $fields['reply_markup'] = json_encode($markup, JSON_UNESCAPED_UNICODE);
        }

        try {
            $response = Http::connectTimeout(5)->timeout(20)
                ->attach('photo', $contents, $filename)
                ->post($this->url('sendPhoto'), $fields);
        } catch (ConnectionException) {
            Log::warning('Telegram sendPhoto: connection failed.');

            return ['ok' => false, 'description' => 'connection failed'];
        }

        return $this->result('sendPhoto', $response->json(), $response->status());
    }

    /** Foydalanuvchi yuborgan faylni yuklab oladi (profil rasmi uchun). */
    public function downloadFile(string $fileId, int $maxBytes): ?string
    {
        $file = $this->call('getFile', ['file_id' => $fileId]);
        $path = $file['result']['file_path'] ?? null;

        if (! ($file['ok'] ?? false) || ! is_string($path) || (int) ($file['result']['file_size'] ?? 0) > $maxBytes) {
            return null;
        }

        try {
            $response = Http::connectTimeout(5)->timeout(20)->get(self::BASE.'/file/bot'.$this->token().'/'.$path);
        } catch (ConnectionException) {
            Log::warning('Telegram file download: connection failed.');

            return null;
        }

        $body = $response->successful() ? $response->body() : '';

        return $body !== '' && strlen($body) <= $maxBytes ? $body : null;
    }

    /** Xabar yuborish mumkinmi: token bor yoki QA fake rejimi yoqilgan. */
    public function canSend(): bool
    {
        return $this->fake() || $this->configured();
    }

    /** QA yoqilgan va fake bayrog'i yoniq: haqiqiy HTTP so'rov yuborilmaydi. */
    public function fake(): bool
    {
        return Qa::enabled() && (bool) config('qa.fake_telegram');
    }

    /**
     * Fake rejim: xabar qa_outbox ga yoziladi, javob haqiqiy kabi. Xabar bo'lmagan chaqiruvlar (getFile, setMyCommands...) jimgina ok.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function fakeCall(string $method, array $params): array
    {
        $isMessage = isset($params['chat_id']) && (str_starts_with($method, 'send') || str_starts_with($method, 'edit'));
        if (! $isMessage) {
            return ['ok' => true, 'result' => true];
        }

        $text = $params['text'] ?? $params['caption'] ?? null;

        try {
            $message = QaMessage::query()->create([
                'chat_id' => (string) $params['chat_id'],
                'method' => $method,
                'text' => $text === null ? null : (string) $text,
                'markup' => is_array($params['reply_markup'] ?? null) ? $params['reply_markup'] : null,
            ]);
        } catch (\Throwable $e) {
            // Jurnal yozilmasa ham asosiy jarayon (buyurtma holati) to'xtamasin.
            Log::warning('QA outbox yozilmadi: '.$e->getMessage());

            return ['ok' => true, 'result' => ['message_id' => 0]];
        }

        return ['ok' => true, 'result' => ['message_id' => $message->id]];
    }

    private function token(): string
    {
        return (string) config('telegram.bot_token');
    }

    private function url(string $method): string
    {
        return self::BASE.'/bot'.$this->token().'/'.$method;
    }

    /** @return array<string, mixed> */
    private function result(string $method, mixed $json, int $status): array
    {
        $json = is_array($json) ? $json : ['ok' => false, 'description' => 'invalid response'];

        if (($json['ok'] ?? false) !== true) {
            $description = (string) ($json['description'] ?? 'unknown error');
            // "message is not modified" zararsiz: tugma ikki marta bosilganda keladi.
            if (! str_contains($description, 'message is not modified')) {
                Log::warning("Telegram {$method} failed.", ['status' => $status, 'description' => $description]);
            }
        }

        return $json;
    }
}
