<?php

namespace App\Services\Telegram\Bot;

use App\Models\Courier;
use App\Services\Couriers\CourierInviteService;
use App\Services\Couriers\CourierService;
use Illuminate\Validation\ValidationException;

/** `/start courier_<token>`: taklif bilan kelgan odam telefon yuboradi va o'z mijoz hisobida kuryer bo'ladi. */
class CourierJoinScreen
{
    public function __construct(
        private CourierInviteService $invites,
        private CourierService $couriers,
    ) {}

    public function ask(BotContext $c, string $token): void
    {
        $courier = $c->user->courier;

        if ($courier !== null) {
            $c->send($c->t($courier->isActive() ? 'courier.already' : 'courier.blocked'), $c->mainKeyboard());

            return;
        }

        if ($this->invites->peek($token) === null) {
            $c->send($c->t('courier.invite_expired'), $c->mainKeyboard());

            return;
        }

        $c->setState(['flow' => 'courier_join', 'token' => $token]);
        $c->send($c->t('courier.ask_phone'), $c->replyKeyboard([[['text' => $c->t('share_phone'), 'request_contact' => true]]]));
    }

    /** @param  array<string, mixed>  $state */
    public function input(BotContext $c, array $state, string $text): void
    {
        try {
            $phone = $this->couriers->cleanPhone($text);
        } catch (ValidationException) {
            $c->send($c->t('checkout.bad_phone'));

            return;
        }

        try {
            $courier = $this->invites->accept((string) ($state['token'] ?? ''), $c->user, $phone);
        } catch (ValidationException $e) {
            $c->clearState();
            $c->send($c->t(array_key_first($e->errors()) === 'invite' ? 'courier.invite_expired' : 'courier.refused'), $c->mainKeyboard());

            return;
        }

        $c->clearState();
        $c->user->refresh();
        $c->send($c->t('courier.joined', ['name' => e($c->user->name)]), $c->mainKeyboard());

        $this->tellInviter($c, $courier);
    }

    /** Taklifni yaratgan xodim Telegramini ulagan bo'lsa, kuryer qo'shilgani haqida xabar oladi. */
    private function tellInviter(BotContext $c, Courier $courier): void
    {
        $inviter = $courier->addedBy;

        if ($inviter === null || $inviter->staff_telegram_id === null) {
            return;
        }

        $locale = in_array((string) $inviter->locale, (array) config('telegram.locales'), true)
            ? (string) $inviter->locale
            : (string) config('telegram.default_locale');

        $c->api->sendMessage((int) $inviter->staff_telegram_id, (string) __('bot.staff_menu.courier_joined', [
            'name' => e($c->user->name),
            'phone' => e($courier->phone),
        ], $locale));
    }
}
