<?php

namespace App\Services\Telegram\Bot;

use App\Services\StaffTelegramService;
use Illuminate\Validation\ValidationException;

/** Xodim ekrani. Hozircha: paneldan olingan kod bilan Telegramni ulash (menyu T2.5 da qo'shiladi). */
class StaffScreen
{
    public function __construct(private StaffTelegramService $links) {}

    public function link(BotContext $c, string $token): void
    {
        try {
            $staff = $this->links->link($token, (int) $c->user->telegram_id, $c->user->telegram_username);
        } catch (ValidationException) {
            $c->send($c->t('staff_link.failed'), $c->mainKeyboard());

            return;
        }

        $c->send($c->t('staff_link.linked', ['name' => e($staff->name)]), $c->mainKeyboard());
    }
}
