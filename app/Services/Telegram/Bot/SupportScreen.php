<?php

namespace App\Services\Telegram\Bot;

use App\Enums\SenderType;
use App\Services\Helpdesk\SupportChatService;
use Illuminate\Support\Str;

/** Support: botdagi xabarlar admin paneldagi "Support inbox" ga tushadi, javob botga qaytadi. */
class SupportScreen
{
    public function __construct(private SupportChatService $chat) {}

    public function open(BotContext $c): void
    {
        $c->setState(['flow' => 'support']);

        $lines = [$c->t('support.intro')];
        $conversation = $this->chat->findOpen($c->user, null);

        if ($conversation) {
            $lines[] = '';
            foreach ($this->chat->latest($conversation)->take(-6) as $message) {
                $who = $c->t('support.from.'.$message->sender_type->value);
                $lines[] = "<b>{$who}:</b> ".e(Str::limit($message->body, 300));
            }
            $this->chat->markRead($conversation, SenderType::Customer);
        }

        $c->send(implode("\n", $lines), ['keyboard' => [[['text' => $c->t('support.end')]], [['text' => $c->t('menu.catalog')], ['text' => $c->t('menu.orders')]]], 'resize_keyboard' => true]);
    }

    public function message(BotContext $c, string $text): void
    {
        $max = (int) config('support.max_length');
        if (mb_strlen($text) > $max) {
            $c->send($c->t('support.too_long', ['max' => $max]));

            return;
        }

        $conversation = $this->chat->openOrCreate($c->user, null);
        $this->chat->send($conversation, $text, SenderType::Customer, $c->user->id);
        $c->send($c->t('support.sent'));
    }

    public function close(BotContext $c): void
    {
        $conversation = $this->chat->findOpen($c->user, null);
        if ($conversation) {
            $this->chat->close($conversation);
        }

        $c->clearState();
        $c->send($c->t('support.closed'), $c->mainKeyboard());
    }
}
