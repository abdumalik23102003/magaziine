#!/usr/bin/env bash
# FAZA B / B2: kuryer ekranlari, buyruqlar, callbacklar. Loyiha ildizida ishga tushiring. Qayta ishga tushirsa ham xavfsiz.
set -euo pipefail
test -f artisan || { echo "artisan topilmadi: loyiha ildizida ishga tushiring"; exit 1; }
test -f app/Support/BotMode.php || { echo "Avval B1 ni bajaring (f-b1-botmode.sh)"; exit 1; }

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK" docs
backup() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; }

# 1) CourierScreen (yangi)
cat > app/Services/Telegram/Bot/CourierScreen.php <<'PHP'
<?php

namespace App\Services\Telegram\Bot;

use App\Models\Courier;
use App\Services\CourierShiftService;
use App\Support\BotMode;
use App\Support\CourierText;
use Illuminate\Validation\ValidationException;

/** Kuryer rejimi ekranlari: bosh panel, smena, ilovaga havolalar va rejim almashtirish. */
class CourierScreen
{
    public function __construct(private CourierShiftService $shifts) {}

    /** Kuryer rejimidagi /start va /menu: salom, pastdagi kuryer menyusi va smena paneli. */
    public function panel(BotContext $c, string $greeting): void
    {
        $c->send($greeting."\n\n".$c->t('help_courier'), $c->mainKeyboard());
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
            $time = $courier->shift_started_at->copy()->setTimezone((string) config('support.hours.timezone', 'Asia/Tashkent'))->format('H:i');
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
        $c->toast($c->t($result === BotMode::COURIER ? 'courier.mode_courier' : 'courier.mode_customer'));

        return $result;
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
PHP

# 2) MenuScreen: kuryer rejimida kuryer paneli, mijoz rejimida "Kuryer rejimiga o'tish"
M=app/Services/Telegram/Bot/MenuScreen.php
if ! grep -q 'CourierScreen' "$M"; then
  backup "$M"
  export BRANCH=$(cat <<'EOT'
        if ($c->mode() === BotMode::COURIER) {
            $this->courier->panel($c, $this->greeting($c));

            return;
        }
EOT
)
  perl -0pi -e '
    s/(namespace App\\Services\\Telegram\\Bot;\n)/$1\nuse App\\Support\\BotMode;\n/;
    s/public function __construct\(private CatalogScreen \$catalog\) \{\}/public function __construct(private CatalogScreen \$catalog, private CourierScreen \$courier) {}/;
    s/(    public function start\(BotContext \$c\): void\n    \{\n        \$c->clearState\(\);\n)/$1\n$ENV{BRANCH}\n/;
    s/(            \$c->staff \? \[\$c->button\(\$c->t\(\x27staff_menu\.open\x27\), \x27st\x27\)\] : \[\],\n)/$1            \$c->user->isCourier() ? [\$c->button(\$c->t(\x27menu.to_courier\x27), \x27cm:courier\x27)] : [],\n/;
    s/\$c->send\(\$c->t\(\x27help\x27\), \$c->mainKeyboard\(\)\);/\$c->send(\$c->t(\$c->mode() === BotMode::COURIER ? \x27help_courier\x27 : \x27help\x27), \$c->mainKeyboard());/;
  ' "$M"
fi
for k in 'CourierScreen $courier' 'BotMode::COURIER' "menu.to_courier" "help_courier"; do
  grep -qF "$k" "$M" || { echo "XATO: $M da '$k' topilmadi (zaxira: $BK)"; exit 1; }
done

# 3) AccountScreen: sozlamalarda rejim tugmasi (faqat kuryerga)
A=app/Services/Telegram/Bot/AccountScreen.php
if ! grep -q "'cm:'" "$A"; then
  backup "$A"
  export ACC=$(cat <<'EOT'
        if ($user->isCourier()) {
            $courierMode = $c->mode() === \App\Support\BotMode::COURIER;
            $rows[] = [$c->button($c->t($courierMode ? 'menu.to_customer' : 'menu.to_courier'), 'cm:'.($courierMode ? 'customer' : 'courier'))];
        }
EOT
)
  perl -0pi -e 's/(            \$rows\[\] = \[\$c->button\(\$c->t\(\x27settings\.disconnect\x27\), \x27dc\x27\)\];\n        \}\n)/$1$ENV{ACC}\n/' "$A"
fi
grep -q "'cm:'" "$A" || { echo "XATO: $A o'zgarmadi (zaxira: $BK)"; exit 1; }

# 4) BotKernel: buyruqlar, callbacklar, kuryer matn tugmalari
K=app/Services/Telegram/Bot/BotKernel.php
if ! grep -q 'courierScreen' "$K"; then
  backup "$K"
  export CONSTS=$(cat <<'EOT'
    /** Kuryer rejimi pastki menyusi (kalitlar bot.menu.*). */
    private const COURIER_MENU = ['courier_app', 'courier_shift', 'courier_orders', 'courier_account', 'to_customer', 'to_courier'];
EOT
)
  export LOOP=$(cat <<'EOT'
        if ($c->user->isCourier()) {
            foreach (self::COURIER_MENU as $key) {
                if ($this->isTranslation($text, 'menu.'.$key)) {
                    $c->clearState();
                    $this->openCourier($c, $key);

                    return;
                }
            }
        }

EOT
)
  export CMD=$(cat <<'EOT'
            $command === 'courier' => $this->switchMode($c, BotMode::COURIER),
            $command === 'customer' => $this->switchMode($c, BotMode::CUSTOMER),
            $command === 'mode' => $this->courierScreen->mode($c),
EOT
)
  export CB=$(cat <<'EOT'
            'cm' => $this->switchMode($c, $arg),
            'cs' => $this->courierScreen->shiftAction($c, $arg),
EOT
)
  export METHODS=$(cat <<'EOT'
    /** Rejimni almashtirib, tegishli bosh ekranni ko'rsatadi (kuryer bo'lmaganga kuryer rejimi berilmaydi). */
    private function switchMode(BotContext $c, string $mode): void
    {
        if ($this->courierScreen->switchTo($c, $mode) !== null) {
            $this->menu->start($c);
        }
    }

    private function openCourier(BotContext $c, string $key): void
    {
        match ($key) {
            'courier_app' => $this->courierScreen->app($c),
            'courier_shift' => $this->courierScreen->shift($c),
            'courier_orders' => $this->courierScreen->orders($c),
            'courier_account' => $this->courierScreen->account($c),
            'to_customer' => $this->switchMode($c, BotMode::CUSTOMER),
            'to_courier' => $this->switchMode($c, BotMode::COURIER),
        };
    }

EOT
)
  perl -0pi -e '
    s/(use App\\Services\\TelegramAuthService;\n)/$1use App\\Support\\BotMode;\n/;
    s/(        private CourierJoinScreen \$courierJoin,\n)/$1        private CourierScreen \$courierScreen,\n/;
    s/(    private const MENU = \[[^\]]*\];\n)/$1\n$ENV{CONSTS}\n/;
    s/(        foreach \(self::MENU as \$key\) \{\n)/$ENV{LOOP}$1/;
    s/(            \$command === \x27website\x27 => \$this->account->website\(\$c\),\n)/$ENV{CMD}\n$1/;
    s/(            \x27st\x27 => \$this->staffScreen->open\(\$c\),\n)/$ENV{CB}\n$1/;
    s/(    \/\*\* callback_data: )/$ENV{METHODS}$1/;
  ' "$K"
fi
for k in 'private CourierScreen $courierScreen' 'COURIER_MENU' 'openCourier' "'cm' =>" "'cs' =>" "=== 'courier' =>" 'use App\Support\BotMode;'; do
  grep -qF "$k" "$K" || { echo "XATO: $K da '$k' topilmadi (zaxira: $BK)"; exit 1; }
done

# 5) Progress hujjati (keyingi sessiya shundan boshlaydi)
cat > docs/progress.md <<'MD'
# Magaziine: TZ v2 bo'yicha progress

Hujjat: `Magaziine Test rejimi, Apartments, API va servislarga ajratish (TZ v2).md`. Tartib (6-bo'lim):
1-guruh S -> F1 -> B -> U -> F0; 2-guruh M -> F3 -> G + F4 -> F2 -> L; 3-guruh D -> R -> F5 -> F6 -> F7.
Har sessiya: umumiy qoidalar (1-bo'lim) + kerakli faza/topshirish yozuvi. Kod `cat`/idempotent `.sh` ko'rinishida.

## Holat (oxirgi yangilanish: B2)

| Faza | Holat | Izoh |
| --- | --- | --- |
| S (so'm) | tayyor | `s1-t1..t5` |
| F1 (test rejimi) | tayyor | `f1-a..f`, QA markazi |
| **B (botda rollar)** | **jarayonda** | B1 tayyor (`f-b1-botmode.sh`: `bot_mode`, `BotMode`, `courierApp`, klaviatura, matnlar). B2 tayyor (`f-b2-courier-screen.sh`: `CourierScreen`, `/courier /customer /mode`, smena callbacklari `cs:*`, rejim `cm:*`, kuryer matn tugmalari). **Qoldi: B3, B4, B5** |
| U (kassa/kuryer UX) | boshlanmagan | |
| F0 (xarita, demo) | boshlanmagan | |
| M, F3, G, F4, L | boshlanmagan | |
| F2 (jonli panel) | qisman | T2.1, T2.3, T2.6 tayyor; T2.2 da `OrderPlaced`, `OrderStatusChanged` bor, `CourierShiftChanged` va `PaymentCollected` yo'q; T2.4 kanban va T2.5 kuryerlar ro'yxati yo'q. F2 qoldig'i F3 va G dan keyin |
| D, R, F5, F6, F7 | boshlanmagan | |

TZ dan tashqari bajarilgan: jonli support chat (`f2-d`), production tayyorgarligi, `php artisan live:check`, `docs/live.md`.

## Faza B qoldig'i (TZ 12.4-12.5)

- **B3:** `BotChatSync` (chatga xos `setMyCommands` va `setChatMenuButton`: kuryerda `courierApp()`, mijozda `app()`, `BotApi` orqali), `CourierJoinScreen` va `CourierService::add` (kuryer qo'shilganda rejim courier + sinxron), bloklash/olib tashlashda mijoz menyusiga qaytarish, `CourierOrderNotifier` xabarlarida `web_app` tugmasi (`courierApp('open')`, `courierApp('orders/{id}')`).
- **B4:** `POST /courier/mode` va `POST /tma/mode` (`Courier/ModeController`, `Tma/ModeController`), `courier/account.blade.php` da "Mijoz rejimi" va `tma/profile.blade.php` da (faqat kuryerga) "Kuryer rejimi" tugmasi.
- **B5:** `tests/Feature/TelegramBot/CourierModeTest.php`: `/courier` kuryerda ilovani ochadi, kuryer bo'lmaganda rad; default rejim; rejim almashadi va saqlanadi; bloklangan kuryer mijoz menyusini oladi; xodim hisobi oldingidek rad etiladi; smena tugmalari (`cs:*`).
MD

echo "Tayyor. Endi: ./vendor/bin/sail artisan test tests/Feature/TelegramBot"
