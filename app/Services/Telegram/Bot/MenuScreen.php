<?php

namespace App\Services\Telegram\Bot;

use App\Support\BotMode;

/** Salomlashish, asosiy menyu va oddiy matnga javob. */
class MenuScreen
{
    public function __construct(private CatalogScreen $catalog, private CourierScreen $courier) {}

    public function start(BotContext $c): void
    {
        $c->clearState();

        if ($c->mode() === BotMode::COURIER) {
            $this->courier->panel($c, $this->greeting($c));

            return;
        }

        $c->send($this->greeting($c)."\n\n".$c->t('welcome'), $c->mainKeyboard());

        $rows = array_values(array_filter([
            $c->appRow(),
            [$c->button($c->t('menu.catalog'), 'cat'), $c->button($c->t('deals'), 'c:d:1')],
            [$c->button($c->t('website'), 'web')],
            $c->staff ? [$c->button($c->t('staff_menu.open'), 'st')] : [],
            $c->user->isCourier() ? [$c->button($c->t('menu.to_courier'), 'cm:courier')] : [],
        ]));

        if ($c->user->isTelegramPlaceholder()) {
            $c->send($c->t('welcome_choose')."\n\n".$c->t('link_hint'), ['inline_keyboard' => $rows]);
        } else {
            $c->send($c->t('welcome_choose'), ['inline_keyboard' => $rows]);
        }
    }

    public function help(BotContext $c): void
    {
        $c->send($c->t($c->mode() === BotMode::COURIER ? 'help_courier' : 'help'), $c->mainKeyboard());
    }

    public function cancel(BotContext $c): void
    {
        $c->clearState();
        $c->send($c->t('cancelled'), $c->mainKeyboard());
    }

    /** Holatsiz yozilgan matn: salomga salom, rahmatga javob, qolganiga qidiruv. */
    public function freeText(BotContext $c, string $text): void
    {
        if (preg_match('/^(ass?alomu?( alaykum)?|salom|привет|здравствуй(те)?|hello|hi|hey)(?!\p{L})/iu', $text)) {
            $c->send($this->greeting($c)."\n".$c->t('how_help'), $c->mainKeyboard());

            return;
        }

        if (preg_match('/^(rahmat|raxmat|спасибо|thanks|thank you)(?!\p{L})/iu', $text)) {
            $c->send($c->t('you_are_welcome'), $c->mainKeyboard());

            return;
        }

        if (mb_strlen($text) < 2) {
            $this->help($c);

            return;
        }

        $this->catalog->search($c, $text);
    }

    private function greeting(BotContext $c): string
    {
        $hour = (int) now()->setTimezone((string) config('support.hours.timezone', 'Asia/Tashkent'))->format('G');
        $part = match (true) {
            $hour >= 5 && $hour < 11 => 'morning',
            $hour >= 11 && $hour < 18 => 'day',
            $hour >= 18 && $hour < 23 => 'evening',
            default => 'night',
        };

        return $c->t('greeting.'.$part, ['name' => e($c->user->name)]);
    }
}
