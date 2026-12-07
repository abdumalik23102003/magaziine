<?php

namespace App\Services\Telegram\Bot;

use App\Models\Courier;
use App\Models\Order;
use App\Services\Couriers\CourierShiftService;
use App\Services\Telegram\BotChatSync;
use App\Services\Telegram\CourierLocationSender;
use App\Support\BotMode;
use App\Support\CourierText;
use App\Support\LocalDay;
use Illuminate\Validation\ValidationException;

/** Kuryer rejimi ekranlari: bosh panel, smena, ilovaga havolalar va rejim almashtirish. */
class CourierScreen
{
    public function __construct(private CourierShiftService $shifts, private BotChatSync $sync) {}

    /** Kuryer rejimidagi /start va /menu: salom, pastdagi kuryer menyusi va smena paneli. */
    public function panel(BotContext $c, string $greeting): void
    {
        $c->send($greeting."\n\n".$c->t('help_courier'), $c->mainKeyboard());
        $this->sync->apply($c->user);
        $this->shift($c);
    }

    /** Smena holati va tugmalari (Boshlash, Pauza, Davom, Tugatish) + kuryer ilovasi tugmasi. */
    public function shift(BotContext $c): void
    {
        $courier = $this->courier($c);

        if ($courier === null) {
            $c->toast($c->t('courier.not_courier'), true);

            return;
        }

        $since = '';
        if ($courier->on_shift && $courier->shift_started_at !== null) {
            $time = $courier->shift_started_at->copy()->setTimezone(LocalDay::timezoneFor($courier->apartment_id))->format('H:i');
            $since = ' · '.__('courier.shift.since', ['time' => $time]);
        }

        if (! $courier->on_shift) {
            $text = '🔴 '.__('courier.shift.off');
            $buttons = [$c->button('▶️ '.__('courier.shift.start'), 'cs:start')];
        } elseif ($courier->on_pause) {
            $text = '⏸ '.__('courier.shift.paused_label').$since;
            $buttons = [$c->button('▶️ '.__('courier.shift.resume'), 'cs:resume'), $c->button('⏹ '.__('courier.shift.end'), 'cs:end')];
        } else {
            $text = '🟢 '.__('courier.shift.on').$since;
            $buttons = [$c->button('⏸ '.__('courier.shift.pause'), 'cs:pause'), $c->button('⏹ '.__('courier.shift.end'), 'cs:end')];
        }

        $c->show($text, array_values(array_filter([$c->courierAppRow(), $buttons])));
    }

    /** Smena tugmalari (callback "cs:amal"): start | pause | resume | end | endy | show. */
    public function shiftAction(BotContext $c, string $action): void
    {
        $courier = $this->courier($c);

        if ($courier === null) {
            $c->toast($c->t('courier.not_courier'), true);

            return;
        }

        try {
            switch ($action) {
                case 'start':
                    $this->shifts->start($courier);
                    $c->toast((string) __('courier.shift.started'));
                    break;
                case 'pause':
                    $this->shifts->pause($courier);
                    $c->toast((string) __('courier.shift.paused'));
                    break;
                case 'resume':
                    $this->shifts->resume($courier);
                    $c->toast((string) __('courier.shift.resumed'));
                    break;
                case 'end':
                    $c->show((string) __('courier.shift.end_confirm'), [[
                        $c->button('✅ '.__('courier.shift.end'), 'cs:endy'),
                        $c->button($c->t('cancel'), 'cs:show'),
                    ]]);

                    return;
                case 'endy':
                    $summary = $this->shifts->end($courier);
                    $c->show($this->summaryText($summary), [[$c->button('🔄 '.$c->t('menu.courier_shift'), 'cs:show')]]);

                    return;
                default:
                    break;
            }
        } catch (ValidationException $e) {
            // Servis xatosi allaqachon foydalanuvchi tilida (courier.error.*).
            $c->toast((string) ($e->errors()['shift'][0] ?? $c->t('error')), true);
        }

        $this->shift($c);
    }

    /** Pastdagi "Kuryer ilovasi" tugmasi (HTTPS bo'lmasa shu yerga tushadi). */
    public function app(BotContext $c): void
    {
        $row = $c->courierAppRow();

        $row !== []
            ? $c->send($c->t('menu.courier_app'), ['inline_keyboard' => [$row]])
            : $c->send($c->t('help_courier'), $c->mainKeyboard());
    }

    /** "Buyurtmalarim": kuryer ilovasining tegishli sahifalari (Variant A). */
    public function orders(BotContext $c): void
    {
        $rows = array_values(array_filter([
            $c->courierAppRow('mine', '🚚 '.__('courier.list.mine_title')),
            $c->courierAppRow('open', '📋 '.__('courier.list.open_title')),
        ]));

        $rows !== []
            ? $c->send($c->t('menu.courier_orders'), ['inline_keyboard' => $rows])
            : $c->send($c->t('help_courier'), $c->mainKeyboard());
    }

    /** "Hisobim": kuryer ilovasining hisob sahifasi. */
    public function account(BotContext $c): void
    {
        $row = $c->courierAppRow('account', $c->t('menu.courier_account'));

        $row !== []
            ? $c->send($c->t('menu.courier_account'), ['inline_keyboard' => [$row]])
            : $c->send($c->t('help_courier'), $c->mainKeyboard());
    }

    /** /mode: joriy rejim va almashtirish tugmasi (faqat kuryerga). */
    public function mode(BotContext $c): void
    {
        if (! $c->user->isCourier()) {
            $c->send($c->t('help'), $c->mainKeyboard());

            return;
        }

        $courierMode = $c->mode() === BotMode::COURIER;

        $c->send(
            $c->t($courierMode ? 'courier.mode_courier' : 'courier.mode_customer'),
            ['inline_keyboard' => [[$c->button($c->t($courierMode ? 'menu.to_customer' : 'menu.to_courier'), 'cm:'.($courierMode ? 'customer' : 'courier'))]]],
        );
    }

    /** Rejimni almashtiradi. Kuryer bo'lmagan hisobga kuryer rejimi berilmaydi (null qaytadi). */
    public function switchTo(BotContext $c, string $mode): ?string
    {
        if ($mode === BotMode::COURIER && ! $c->user->isCourier()) {
            $c->toast($c->t('courier.not_courier'), true);

            return null;
        }

        $result = BotMode::set($c->user, $mode);

        if ($c->user->isCourier()) {
            $this->sync->apply($c->user);
        }

        $c->toast($c->t($result === BotMode::COURIER ? 'courier.mode_courier' : 'courier.mode_customer'));

        return $result;
    }

    /** Callback "cl:ID": buyurtma lokatsiyasini kuryerning o'ziga yuboradi (faqat o'z buyurtmasi). */
    public function sendLocation(BotContext $c, int $orderId): void
    {
        $courier = $this->courier($c);
        $order = $courier ? Order::query()->where('courier_id', $courier->id)->whereKey($orderId)->first() : null;

        if ($courier === null || $order === null || ! $order->hasLocation()) {
            $c->toast($c->t('courier.location_none'), true);

            return;
        }

        app(CourierLocationSender::class)->send($order, $courier)
            ? $c->toast($c->t('courier.location_sent'))
            : $c->toast($c->t('courier.location_none'), true);
    }

    private function courier(BotContext $c): ?Courier
    {
        // Servis bazadan yangilaydi: eski relation qolib ketmasin.
        $c->user->unsetRelation('courier');

        return $c->user->isCourier() ? $c->user->courier : null;
    }

    /** @param  array{orders: int, collected: string, to_hand_over: string, started_at: string, ended_at: string}  $s */
    private function summaryText(array $s): string
    {
        return '<b>'.__('courier.shift.summary_title').'</b>'."\n"
            .__('courier.shift.summary_time').': '.e($s['started_at']).' – '.e($s['ended_at'])."\n"
            .__('courier.shift.summary_orders').': '.(int) $s['orders']."\n"
            .__('courier.shift.summary_collected').': '.e(CourierText::money($s['collected']))."\n"
            .'<b>'.__('courier.shift.summary_hand_over').': '.e(CourierText::money($s['to_hand_over'])).'</b>';
    }
}
