#!/usr/bin/env bash
# kuryer-f2-t5-xodim-menyu.sh  |  FAZA 2, T2.5: botda xodim menyusi
# Loyiha ildizida:  bash kuryer-f2-t5-xodim-menyu.sh   (avval kuryer-f2-t4-xodim-telegram.sh ishga tushirilgan bo'lishi kerak)
# Nima qiladi:
#   - Faqat `staff_telegram_id` ulangan faol xodimga "Xodim menyusi" (/staff va /start dagi tugma)
#   - Kuryer qo'shish (bir martalik havola + "Yuborish"), kuryerlar ro'yxati, kartasi, bloklash/ochish, olib tashlash
#   - Admin/moderator kuryerni boshqaradi, operator faqat menyuni ko'radi (CourierPolicy bilan bir xil qoida)
#   - Kuryer havola orqali qo'shilganda taklif yaratgan xodimga bot xabar yuboradi
#   - Telegramni uzish (tasdiq bilan)
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Services/StaffTelegramService.php ] || { echo "Xato: avval kuryer-f2-t4-xodim-telegram.sh ni ishga tushiring." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f2t5"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/6 BotContext va MenuScreen"
bk app/Services/Telegram/Bot/BotContext.php
bk app/Services/Telegram/Bot/MenuScreen.php
python3 - <<'PY'
import pathlib

def patch(path, fn):
    p = pathlib.Path(path)
    src = p.read_text()
    out = fn(src)
    if out != src:
        p.write_text(out)
        print("  yangilandi:", path)
    else:
        print("  o'zgarishsiz:", path)

def must_replace(src, old, new):
    assert old in src, "Topilmadi: " + old[:80]
    return src.replace(old, new, 1)

def context(src):
    if "public ?User $staff" in src:
        return src
    return must_replace(src, "        private bool $editable = false,\n    ) {}",
                        "        private bool $editable = false,\n        /** Shu Telegram ulangan faol xodim (bo'lmasa null): xodim menyusi faqat shu uchun. */\n        public ?User $staff = null,\n    ) {}")
patch("app/Services/Telegram/Bot/BotContext.php", context)

def menu(src):
    if "staff_menu.open" in src:
        return src
    return must_replace(src, "            [$c->button($c->t('website'), 'web')],\n        ]));",
                        "            [$c->button($c->t('website'), 'web')],\n            $c->staff ? [$c->button($c->t('staff_menu.open'), 'st')] : [],\n        ]));")
patch("app/Services/Telegram/Bot/MenuScreen.php", menu)
PY

echo ">> 2/6 StaffScreen (to'liq)"
bk app/Services/Telegram/Bot/StaffScreen.php
cat > app/Services/Telegram/Bot/StaffScreen.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Models\Courier;
use App\Models\User;
use App\Services\CourierInviteService;
use App\Services\CourierService;
use App\Services\StaffTelegramService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Xodim ekrani: Telegramni ulash va "Xodim menyusi" (kuryer qo'shish, ro'yxat, bloklash).
 * Har bosishda xodim BotKernel tomonidan qayta aniqlanadi ($c->staff): roli olingan xodimning eski tugmalari ishlamaydi.
 */
class StaffScreen
{
    private const PER_PAGE = 8;

    public function __construct(
        private StaffTelegramService $links,
        private CourierService $courierService,
        private CourierInviteService $invites,
    ) {}

    /** Paneldan olingan kod bilan shu Telegramni xodimga ulaydi. */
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

    /** /staff buyrug'i va "st" tugmasi. */
    public function open(BotContext $c): void
    {
        $staff = $c->staff;

        if ($staff === null) {
            // Xodim bo'lmaganlarga bu bo'lim bor-yo'qligi bildirilmaydi.
            $c->callbackId !== null
                ? $c->toast($c->t('staff_menu.no_access'), true)
                : $c->send($c->t('help'), $c->mainKeyboard());

            return;
        }

        $rows = [];
        if ($this->canManageCouriers($staff)) {
            $rows[] = [
                $c->button($c->t('staff_menu.add_courier'), 'stn'),
                $c->button($c->t('staff_menu.couriers'), 'stl:1'),
            ];
        }
        $rows[] = [$c->button($c->t('staff_menu.unlink'), 'stu')];

        $c->show($c->t('staff_menu.title', [
            'name' => e($staff->name),
            'role' => $c->t('staff_menu.role.'.Str::lower((string) $staff->role->value)),
        ]), $rows);
    }

    /** "stn": bir martalik kuryer taklif havolasi. */
    public function invite(BotContext $c): void
    {
        $staff = $this->manager($c);
        if ($staff === null) {
            return;
        }

        $issued = $this->invites->issue($staff);
        $head = $c->t('staff_menu.invite', ['hours' => CourierInviteService::TTL_HOURS]);
        $rows = [[$c->button($c->t('back'), 'st')]];

        if ($issued['url'] === null) {
            // Bot username noma'lum: kuryer buyruqni o'zi yuboradi.
            $c->send($head."\n\n".$c->t('staff_menu.invite_command')."\n<code>/start ".CourierInviteService::PREFIX.$issued['token'].'</code>', ['inline_keyboard' => $rows]);

            return;
        }

        // "Yuborish": Telegram o'zi chat tanlatadi, havola kerakli odamga ketadi.
        $share = 'https://t.me/share/url?url='.rawurlencode($issued['url']).'&text='.rawurlencode($c->t('staff_menu.share_text'));
        array_unshift($rows, [['text' => $c->t('staff_menu.share'), 'url' => $share]]);

        $c->send($head."\n\n<code>".e($issued['url']).'</code>', ['inline_keyboard' => $rows]);
    }

    /** "stl:<sahifa>": kuryerlar ro'yxati. */
    public function listCouriers(BotContext $c, int $page): void
    {
        if ($this->manager($c) === null) {
            return;
        }

        $page = max(1, $page);
        $total = Courier::query()->count();

        if ($total === 0) {
            $c->show($c->t('staff_menu.no_couriers'), [[$c->button($c->t('back'), 'st')]]);

            return;
        }

        $rows = [];
        $items = Courier::query()->with('user')->orderByDesc('id')->forPage($page, self::PER_PAGE)->get();

        foreach ($items as $courier) {
            $label = ($courier->isActive() ? '🟢 ' : '⛔ ').($courier->user?->name ?? '—').' · '.$courier->phone;
            $rows[] = [$c->button(mb_strimwidth($label, 0, 48, '…'), 'stv:'.$courier->id)];
        }

        $nav = [];
        if ($page > 1) {
            $nav[] = $c->button('⬅️', 'stl:'.($page - 1));
        }
        if ($page * self::PER_PAGE < $total) {
            $nav[] = $c->button('➡️', 'stl:'.($page + 1));
        }
        if ($nav !== []) {
            $rows[] = $nav;
        }
        $rows[] = [$c->button($c->t('back'), 'st')];

        $c->show($c->t('staff_menu.list_title', ['count' => $total]), $rows);
    }

    /** "stv:<id>": kuryer kartasi. */
    public function view(BotContext $c, int $id): void
    {
        $courier = $this->find($c, $id);

        if ($courier !== null) {
            $this->card($c, $courier);
        }
    }

    /** "stb:<id>": bloklash yoki blokdan chiqarish uchun tasdiq. */
    public function askToggle(BotContext $c, int $id): void
    {
        $courier = $this->find($c, $id);
        if ($courier === null) {
            return;
        }

        $c->show($c->t('staff_menu.'.($courier->isActive() ? 'confirm_block' : 'confirm_unblock'), [
            'name' => e($courier->user?->name ?? '—'),
        ]), [[$c->button($c->t('yes'), 'stby:'.$courier->id), $c->button($c->t('no'), 'stv:'.$courier->id)]]);
    }

    /** "stby:<id>": bloklash yoki blokdan chiqarish. */
    public function toggle(BotContext $c, int $id): void
    {
        $courier = $this->find($c, $id);
        if ($courier === null) {
            return;
        }

        try {
            if ($courier->isActive()) {
                $this->courierService->block($courier, $c->staff);
                $done = 'blocked_done';
            } else {
                $this->courierService->unblock($courier, $c->staff);
                $done = 'unblocked_done';
            }
        } catch (ValidationException) {
            $c->toast($c->t('staff_menu.refused'), true);
            $this->card($c, $courier);

            return;
        }

        $c->toast($c->t('staff_menu.'.$done));
        $this->card($c, $courier->fresh('user') ?? $courier);
    }

    /** "str:<id>": olib tashlash uchun tasdiq. */
    public function askRemove(BotContext $c, int $id): void
    {
        $courier = $this->find($c, $id);
        if ($courier === null) {
            return;
        }

        $c->show($c->t('staff_menu.confirm_remove', ['name' => e($courier->user?->name ?? '—')]), [
            [$c->button($c->t('yes'), 'stry:'.$courier->id), $c->button($c->t('no'), 'stv:'.$courier->id)],
        ]);
    }

    /** "stry:<id>": kuryerlikdan olib tashlash. */
    public function remove(BotContext $c, int $id): void
    {
        $courier = $this->find($c, $id);
        if ($courier === null) {
            return;
        }

        try {
            $this->courierService->remove($courier, $c->staff);
        } catch (ValidationException $e) {
            $c->toast($c->t(array_key_first($e->errors()) === 'courier' ? 'staff_menu.has_orders' : 'staff_menu.refused'), true);
            $this->card($c, $courier);

            return;
        }

        $c->toast($c->t('staff_menu.removed_done'));
        $this->listCouriers($c, 1);
    }

    /** "stu": Telegramni uzish uchun tasdiq. */
    public function askUnlink(BotContext $c): void
    {
        if ($this->staff($c) === null) {
            return;
        }

        $c->show($c->t('staff_menu.confirm_unlink'), [
            [$c->button($c->t('yes'), 'stuy'), $c->button($c->t('no'), 'st')],
        ]);
    }

    /** "stuy": Telegramni uzish. */
    public function unlink(BotContext $c): void
    {
        $staff = $this->staff($c);
        if ($staff === null) {
            return;
        }

        $this->links->unlink($staff);
        $c->show($c->t('staff_menu.unlinked'));
    }

    private function card(BotContext $c, Courier $courier): void
    {
        $c->show($c->t('staff_menu.courier_card', [
            'name' => e($courier->user?->name ?? '—'),
            'phone' => e($courier->phone),
            'vehicle' => $c->t('staff_menu.vehicle.'.$courier->vehicle->value),
            'rate' => $courier->delivery_rate,
            'status' => $c->t('staff_menu.status.'.$courier->status->value),
            'shift' => $c->t('staff_menu.shift.'.($courier->on_shift ? 'on' : 'off')),
        ]), [
            [$c->button($c->t($courier->isActive() ? 'staff_menu.block' : 'staff_menu.unblock'), 'stb:'.$courier->id)],
            [$c->button($c->t('staff_menu.remove'), 'str:'.$courier->id)],
            [$c->button($c->t('back'), 'stl:1')],
        ]);
    }

    private function find(BotContext $c, int $id): ?Courier
    {
        if ($this->manager($c) === null) {
            return null;
        }

        $courier = Courier::query()->with('user')->find($id);

        if ($courier === null) {
            $c->toast($c->t('staff_menu.not_found'), true);
            $this->listCouriers($c, 1);
        }

        return $courier;
    }

    /** Xodim (har qanday rol). Xodim bo'lmasa rad etiladi. */
    private function staff(BotContext $c): ?User
    {
        if ($c->staff === null) {
            $c->toast($c->t('staff_menu.no_access'), true);
        }

        return $c->staff;
    }

    /** Kuryerni boshqara oladigan xodim (admin va moderator). */
    private function manager(BotContext $c): ?User
    {
        $staff = $this->staff($c);

        if ($staff !== null && ! $this->canManageCouriers($staff)) {
            $c->toast($c->t('staff_menu.no_access'), true);

            return null;
        }

        return $staff;
    }

    private function canManageCouriers(User $staff): bool
    {
        return $staff->can('create', Courier::class);
    }
}
EOF
echo "  yozildi: StaffScreen"

echo ">> 3/6 CourierJoinScreen: taklif yaratgan xodimga xabar"
bk app/Services/Telegram/Bot/CourierJoinScreen.php
cat > app/Services/Telegram/Bot/CourierJoinScreen.php <<'EOF'
<?php

namespace App\Services\Telegram\Bot;

use App\Models\Courier;
use App\Services\CourierInviteService;
use App\Services\CourierService;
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
EOF
echo "  yozildi: CourierJoinScreen"

echo ">> 4/6 BotKernel ulanishi"
bk app/Services/Telegram/Bot/BotKernel.php
python3 - <<'PY'
import pathlib

p = pathlib.Path("app/Services/Telegram/Bot/BotKernel.php")
src = p.read_text()
if "staffLinks" in src:
    print("  o'zgarishsiz:", p)
else:
    def must_replace(s, old, new):
        assert old in s, "Topilmadi: " + old[:80]
        return s.replace(old, new, 1)

    # xodim servisi
    src = must_replace(src, "        private StaffScreen $staffScreen,\n    ) {}",
                       "        private StaffScreen $staffScreen,\n        private StaffTelegramService $staffLinks,\n    ) {}")
    # har update uchun xodim qayta aniqlanadi
    src = must_replace(src, "            $callback !== null && isset($message['text']),\n        );",
                       "            $callback !== null && isset($message['text']),\n            staff: $this->staffLinks->staffFor((int) $from['id']),\n        );")
    # /staff (kodsiz) menyuni ochadi; kodli varianti T2.4 da qo'shilgan
    src = must_replace(src, "            $command === 'staff' && $argument !== '' => $this->staffScreen->link($c, $argument),\n",
                       "            $command === 'staff' && $argument !== '' => $this->staffScreen->link($c, $argument),\n"
                       "            $command === 'staff' => $this->staffScreen->open($c),\n")
    # tugmalar
    src = must_replace(src, "            'sx' => $this->support->close($c),\n            default => null,",
                       "            'sx' => $this->support->close($c),\n"
                       "            'st' => $this->staffScreen->open($c),\n"
                       "            'stn' => $this->staffScreen->invite($c),\n"
                       "            'stl' => $this->staffScreen->listCouriers($c, max(1, $id)),\n"
                       "            'stv' => $this->staffScreen->view($c, $id),\n"
                       "            'stb' => $this->staffScreen->askToggle($c, $id),\n"
                       "            'stby' => $this->staffScreen->toggle($c, $id),\n"
                       "            'str' => $this->staffScreen->askRemove($c, $id),\n"
                       "            'stry' => $this->staffScreen->remove($c, $id),\n"
                       "            'stu' => $this->staffScreen->askUnlink($c),\n"
                       "            'stuy' => $this->staffScreen->unlink($c),\n"
                       "            default => null,")
    p.write_text(src)
    print("  yangilandi:", p)
PY

echo ">> 5/6 Tarjimalar (uz, ru, en)"
for L in uz ru en; do bk "lang/$L/bot.php"; done
python3 - <<'PY'
import pathlib

BLOCKS = {
"uz": '''    'staff_menu' => [
        'open' => '🛠 Xodim menyusi',
        'title' => "🛠 <b>Xodim menyusi</b>\\n:name · :role",
        'role' => ['admin' => 'Admin', 'moderator' => 'Moderator', 'operator' => 'Operator'],
        'add_courier' => "➕ Kuryer qo'shish",
        'couriers' => '🚴 Kuryerlar',
        'unlink' => '🔌 Telegramni uzish',
        'no_access' => "Bu bo'lim faqat xodimlar uchun.",
        'not_found' => 'Kuryer topilmadi.',
        'invite' => "🔗 <b>Kuryer taklif havolasi</b>\\nBir martalik, :hours soat amal qiladi. Uni kuryer bo'ladigan odamga yuboring: u botda telefonini yuboradi va kuryer bo'ladi.\\n\\n⚠️ Havolani faqat o'sha odamga bering.",
        'invite_command' => "Bot nomi noma'lum, shuning uchun havola yaratilmadi. Kuryer botga shu buyruqni yuborsin:",
        'share' => '📤 Yuborish',
        'share_text' => "Kuryer bo'lish taklifi",
        'no_couriers' => "Hali kuryer yo'q. «➕ Kuryer qo'shish» ni bosing.",
        'list_title' => '🚴 <b>Kuryerlar</b> (:count)',
        'courier_card' => "🚴 <b>:name</b>\\n📱 :phone\\n🛵 :vehicle\\n💵 Yetkazish haqi: :rate USD\\n📍 Holat: :status\\n⏱ Smena: :shift",
        'vehicle' => ['none' => 'piyoda', 'bike' => 'velosiped', 'moto' => 'moto', 'car' => 'mashina'],
        'status' => ['active' => 'faol', 'blocked' => 'bloklangan'],
        'shift' => ['on' => 'ochiq', 'off' => 'yopiq'],
        'block' => '⛔ Bloklash',
        'unblock' => '✅ Blokdan chiqarish',
        'remove' => '🗑 Olib tashlash',
        'confirm_block' => "<b>:name</b> bloklansinmi? Ochiq smenasi yopiladi va u yangi buyurtma ola olmaydi.",
        'confirm_unblock' => '<b>:name</b> blokdan chiqarilsinmi?',
        'confirm_remove' => "<b>:name</b> kuryerlikdan olib tashlansinmi? Mijoz hisobi saqlanadi.",
        'blocked_done' => 'Bloklandi.',
        'unblocked_done' => 'Blokdan chiqarildi.',
        'removed_done' => 'Olib tashlandi.',
        'has_orders' => 'Kuryerda faol buyurtmalar bor. Avval ularni boshqa kuryerga biriktiring.',
        'refused' => "Bajarib bo'lmadi.",
        'confirm_unlink' => "Bu Telegramni xodim hisobingizdan uzamizmi? Xodim menyusi shu Telegramda yo'qoladi.",
        'unlinked' => 'Telegram uzildi.',
        'courier_joined' => "🚴 <b>:name</b> (:phone) sizning taklifingiz bilan kuryer bo'ldi.",
    ],
''',
"ru": '''    'staff_menu' => [
        'open' => '🛠 Меню сотрудника',
        'title' => "🛠 <b>Меню сотрудника</b>\\n:name · :role",
        'role' => ['admin' => 'Админ', 'moderator' => 'Модератор', 'operator' => 'Оператор'],
        'add_courier' => '➕ Добавить курьера',
        'couriers' => '🚴 Курьеры',
        'unlink' => '🔌 Отключить Telegram',
        'no_access' => 'Этот раздел только для сотрудников.',
        'not_found' => 'Курьер не найден.',
        'invite' => "🔗 <b>Ссылка-приглашение для курьера</b>\\nОдноразовая, действует :hours ч. Отправьте её тому, кто станет курьером: он отправит боту свой телефон и станет курьером.\\n\\n⚠️ Давайте ссылку только этому человеку.",
        'invite_command' => 'Имя бота неизвестно, поэтому ссылка не создана. Пусть курьер отправит боту эту команду:',
        'share' => '📤 Отправить',
        'share_text' => 'Приглашение стать курьером',
        'no_couriers' => 'Курьеров пока нет. Нажмите «➕ Добавить курьера».',
        'list_title' => '🚴 <b>Курьеры</b> (:count)',
        'courier_card' => "🚴 <b>:name</b>\\n📱 :phone\\n🛵 :vehicle\\n💵 Оплата за доставку: :rate USD\\n📍 Статус: :status\\n⏱ Смена: :shift",
        'vehicle' => ['none' => 'пешком', 'bike' => 'велосипед', 'moto' => 'мото', 'car' => 'машина'],
        'status' => ['active' => 'активен', 'blocked' => 'заблокирован'],
        'shift' => ['on' => 'открыта', 'off' => 'закрыта'],
        'block' => '⛔ Заблокировать',
        'unblock' => '✅ Разблокировать',
        'remove' => '🗑 Убрать из курьеров',
        'confirm_block' => '<b>:name</b>: заблокировать? Открытая смена закроется, новые заказы он получать не сможет.',
        'confirm_unblock' => '<b>:name</b>: разблокировать?',
        'confirm_remove' => '<b>:name</b>: убрать из курьеров? Аккаунт покупателя сохранится.',
        'blocked_done' => 'Заблокирован.',
        'unblocked_done' => 'Разблокирован.',
        'removed_done' => 'Убран из курьеров.',
        'has_orders' => 'У курьера есть активные заказы. Сначала передайте их другому курьеру.',
        'refused' => 'Не удалось выполнить.',
        'confirm_unlink' => 'Отключить этот Telegram от вашего аккаунта сотрудника? Меню сотрудника в нём пропадёт.',
        'unlinked' => 'Telegram отключён.',
        'courier_joined' => '🚴 <b>:name</b> (:phone) стал курьером по вашему приглашению.',
    ],
''',
"en": '''    'staff_menu' => [
        'open' => '🛠 Staff menu',
        'title' => "🛠 <b>Staff menu</b>\\n:name · :role",
        'role' => ['admin' => 'Admin', 'moderator' => 'Moderator', 'operator' => 'Operator'],
        'add_courier' => '➕ Add courier',
        'couriers' => '🚴 Couriers',
        'unlink' => '🔌 Disconnect Telegram',
        'no_access' => 'This section is for staff only.',
        'not_found' => 'Courier not found.',
        'invite' => "🔗 <b>Courier invite link</b>\\nOne-time, valid for :hours hours. Send it to the person who will become a courier: they share their phone with the bot and become a courier.\\n\\n⚠️ Give the link only to that person.",
        'invite_command' => 'The bot username is unknown, so no link was created. Ask the courier to send this command to the bot:',
        'share' => '📤 Send',
        'share_text' => 'Invitation to become a courier',
        'no_couriers' => 'No couriers yet. Tap “➕ Add courier”.',
        'list_title' => '🚴 <b>Couriers</b> (:count)',
        'courier_card' => "🚴 <b>:name</b>\\n📱 :phone\\n🛵 :vehicle\\n💵 Delivery fee: :rate USD\\n📍 Status: :status\\n⏱ Shift: :shift",
        'vehicle' => ['none' => 'on foot', 'bike' => 'bicycle', 'moto' => 'motorbike', 'car' => 'car'],
        'status' => ['active' => 'active', 'blocked' => 'blocked'],
        'shift' => ['on' => 'open', 'off' => 'closed'],
        'block' => '⛔ Block',
        'unblock' => '✅ Unblock',
        'remove' => '🗑 Remove',
        'confirm_block' => 'Block <b>:name</b>? Their open shift will be closed and they will not get new orders.',
        'confirm_unblock' => 'Unblock <b>:name</b>?',
        'confirm_remove' => 'Remove <b>:name</b> from couriers? The customer account is kept.',
        'blocked_done' => 'Blocked.',
        'unblocked_done' => 'Unblocked.',
        'removed_done' => 'Removed.',
        'has_orders' => 'This courier has active orders. Reassign them first.',
        'refused' => 'Could not do that.',
        'confirm_unlink' => 'Disconnect this Telegram from your staff account? The staff menu will disappear here.',
        'unlinked' => 'Telegram disconnected.',
        'courier_joined' => '🚴 <b>:name</b> (:phone) became a courier with your invite.',
    ],
''',
}

for locale, block in BLOCKS.items():
    path = pathlib.Path(f"lang/{locale}/bot.php")
    src = path.read_text()
    if "    'staff_menu' => [" in src:
        print("  o'zgarishsiz:", path)
        continue
    end = src.rstrip().rfind("];")
    assert end != -1, f"{path}: oxirgi ]; topilmadi"
    path.write_text(src[:end] + block + src[end:])
    print("  yangilandi:", path)
PY

echo ">> 6/6 Test"
cat > tests/Feature/CourierStaffBotTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\CourierStatus;
use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\CourierInvite;
use App\Models\Order;
use App\Models\User;
use App\Services\CourierInviteService;
use App\Services\Telegram\Bot\BotKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierStaffBotTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_TG = 900;

    private const OPERATOR_TG = 901;

    private const PERSON_TG = 555;

    private int $update = 0;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST', 'telegram.bot_username' => 'shop_bot']);

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->admin = $this->staff('admin', self::ADMIN_TG);
        $this->operator = $this->staff('operator', self::OPERATOR_TG);

        // Oddiy mijoz (kelajakdagi kuryer).
        $person = User::factory()->create(['name' => 'Future Courier']);
        $person->forceFill(['telegram_id' => self::PERSON_TG, 'locale' => 'en'])->save();
    }

    private function staff(string $role, int $telegramId): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'staff_telegram_id' => $telegramId])->save();

        return $user;
    }

    private function say(string $text, int $from = self::ADMIN_TG): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Tg', 'language_code' => 'en'],
                'chat' => ['id' => $from, 'type' => 'private'],
                'text' => $text,
            ],
        ]);
    }

    private function press(string $data, int $from = self::ADMIN_TG): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'callback_query' => [
                'id' => 'cb'.$this->update,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Tg', 'language_code' => 'en'],
                'data' => $data,
                'message' => ['message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'], 'text' => 'screen'],
            ],
        ]);
    }

    private function assertReplied(string $needle): void
    {
        Http::assertSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    private function assertNotReplied(string $needle): void
    {
        Http::assertNotSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    /** Yuborilgan tugmalardan birida shu callback_data bormi. */
    private function assertButton(string $callback): void
    {
        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()['reply_markup'] ?? []), '"callback_data":"'.$callback.'"'));
    }

    private function assertNoButton(string $callback): void
    {
        Http::assertNotSent(fn (Request $r) => str_contains(json_encode($r->data()['reply_markup'] ?? []), '"callback_data":"'.$callback.'"'));
    }

    private function courier(string $name = 'Jasur Kuryer', string $phone = '+998901112233'): Courier
    {
        return Courier::factory()->for(User::factory()->create(['name' => $name]))->create(['phone' => $phone]);
    }

    // ---- Menyu ko'rinishi ----

    public function test_a_linked_admin_opens_the_staff_menu_with_courier_buttons(): void
    {
        $this->say('/staff');

        $this->assertReplied('Staff menu');
        $this->assertButton('stn');
        $this->assertButton('stl:1');
        $this->assertButton('stu');
    }

    public function test_an_operator_sees_the_menu_but_no_courier_management(): void
    {
        $this->say('/staff', self::OPERATOR_TG);

        $this->assertReplied('Staff menu');
        $this->assertNoButton('stn');
        $this->assertNoButton('stl:1');
        $this->assertButton('stu');
    }

    public function test_an_ordinary_customer_gets_no_staff_menu(): void
    {
        $this->say('/staff', self::PERSON_TG);

        $this->assertNotReplied('Staff menu');
        $this->assertReplied('Choose a section');
    }

    public function test_the_start_screen_shows_the_staff_button_only_to_staff(): void
    {
        $this->say('/start', self::PERSON_TG);
        $this->assertNoButton('st');

        $this->say('/start', self::ADMIN_TG);
        $this->assertButton('st');
    }

    // ---- Kuryer qo'shish ----

    public function test_the_admin_creates_an_invite_and_the_courier_joins_with_it(): void
    {
        $this->press('stn');

        $this->assertSame(1, CourierInvite::query()->count());
        $this->assertSame($this->admin->id, CourierInvite::query()->sole()->created_by);

        $text = (string) Http::recorded()
            ->map(fn (array $pair): string => (string) ($pair[0]->data()['text'] ?? ''))
            ->filter(fn (string $text): bool => str_contains($text, 'start=courier_'))
            ->last();
        $this->assertSame(1, preg_match('#start=courier_([A-Za-z0-9]+)#', $text, $m), $text);
        // Havola "Yuborish" tugmasi bilan birga keladi.
        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()['reply_markup'] ?? []), 't.me\/share\/url'));

        $this->say('/start courier_'.$m[1], self::PERSON_TG);
        $this->say('+998 90 123 45 67', self::PERSON_TG);

        $courier = Courier::query()->sole();
        $this->assertSame('+998 90 123 45 67', $courier->phone);
        $this->assertSame($this->admin->id, $courier->added_by);

        // Taklifni yaratgan xodim Telegramiga xabar oladi.
        Http::assertSent(fn (Request $r) => (int) ($r->data()['chat_id'] ?? 0) === self::ADMIN_TG
            && str_contains((string) ($r->data()['text'] ?? ''), 'became a courier'));
    }

    public function test_an_operator_cannot_create_invites_even_with_a_stale_button(): void
    {
        $this->press('stn', self::OPERATOR_TG);

        $this->assertReplied('This section is for staff only.');
        $this->assertSame(0, CourierInvite::query()->count());
    }

    public function test_a_customer_cannot_use_staff_buttons(): void
    {
        $courier = $this->courier();

        $this->press('stn', self::PERSON_TG);
        $this->press('stby:'.$courier->id, self::PERSON_TG);
        $this->press('stry:'.$courier->id, self::PERSON_TG);

        $this->assertSame(0, CourierInvite::query()->count());
        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
        $this->assertNotNull(Courier::query()->find($courier->id));
    }

    // ---- Ro'yxat, karta, bloklash ----

    public function test_the_list_shows_couriers_and_paginates(): void
    {
        $couriers = collect(range(1, 9))->map(fn (int $i): Courier => $this->courier('Courier '.$i, '+99890000000'.$i));

        $this->press('stl:1');
        $this->assertButton('stl:2');
        // Eng yangisi birinchi sahifada, eng eskisi ikkinchida.
        $this->assertButton('stv:'.$couriers->last()->id);
        $this->assertNoButton('stv:'.$couriers->first()->id);

        $this->press('stl:2');
        $this->assertButton('stv:'.$couriers->first()->id);
    }

    public function test_an_empty_list_has_a_hint(): void
    {
        $this->press('stl:1');

        $this->assertReplied('No couriers yet');
    }

    public function test_the_card_shows_the_courier_details(): void
    {
        $courier = $this->courier();

        $this->press('stv:'.$courier->id);

        $this->assertReplied('Jasur Kuryer');
        $this->assertReplied('+998901112233');
        $this->assertReplied('active');
        $this->assertButton('stb:'.$courier->id);
        $this->assertButton('str:'.$courier->id);
    }

    public function test_blocking_and_unblocking_need_a_confirmation(): void
    {
        $courier = $this->courier();

        $this->press('stb:'.$courier->id);
        $this->assertReplied('Block ');
        // Tasdiqsiz hech narsa o'zgarmaydi.
        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);

        $this->press('stby:'.$courier->id);
        $this->assertSame(CourierStatus::Blocked, $courier->fresh()->status);
        $this->assertReplied('blocked');

        $this->press('stb:'.$courier->id);
        $this->assertReplied('Unblock ');
        $this->press('stby:'.$courier->id);
        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
    }

    public function test_an_operator_cannot_block_a_courier(): void
    {
        $courier = $this->courier();

        $this->press('stby:'.$courier->id, self::OPERATOR_TG);
        $this->press('stry:'.$courier->id, self::OPERATOR_TG);

        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
        $this->assertNotNull(Courier::query()->find($courier->id));
        $this->assertReplied('This section is for staff only.');
    }

    public function test_a_courier_is_removed_but_not_while_delivering(): void
    {
        $busy = $this->courier('Busy One', '+998901000001');
        Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::OnTheWay,
            'total_price' => '10.00',
            'courier_id' => $busy->id,
        ]);

        $this->press('str:'.$busy->id);
        $this->assertReplied('Remove ');
        $this->press('stry:'.$busy->id);
        $this->assertReplied('has active orders');
        $this->assertNotNull(Courier::query()->find($busy->id));

        $free = $this->courier('Free One', '+998901000002');
        $this->press('stry:'.$free->id);

        $this->assertNull(Courier::query()->find($free->id));
        // Mijoz hisobi saqlanadi.
        $this->assertNotNull(User::query()->find($free->user_id));
    }

    public function test_an_unknown_courier_is_reported(): void
    {
        $this->press('stv:99999');

        $this->assertReplied('Courier not found.');
    }

    // ---- Uzish va rol o'zgarishi ----

    public function test_unlinking_asks_first_and_then_removes_the_staff_menu(): void
    {
        $this->press('stu');
        $this->assertReplied('Disconnect this Telegram');
        $this->assertSame(self::ADMIN_TG, (int) $this->admin->fresh()->staff_telegram_id);

        $this->press('stuy');
        $this->assertNull($this->admin->fresh()->staff_telegram_id);

        $this->say('/staff');
        $this->assertReplied('Choose a section');
    }

    public function test_losing_the_role_removes_access_immediately(): void
    {
        $this->admin->forceFill(['role' => 'customer'])->save();

        $this->press('stn');

        $this->assertReplied('This section is for staff only.');
        $this->assertSame(0, CourierInvite::query()->count());
    }

    public function test_the_invite_service_still_works_without_the_bot_username(): void
    {
        config(['telegram.bot_username' => '']);
        // Token faqat bot username bo'lmaganda ham beriladi.
        $issued = app(CourierInviteService::class)->issue($this->admin);

        $this->assertNull($issued['url']);
        $this->assertSame(40, strlen($issued['token']));
    }
}
EOF
echo "  yozildi: tests/Feature/CourierStaffBotTest.php"

cat <<'DONE'

==================== T2.5 TAYYOR ====================
Botda: /staff (yoki /start dagi "Xodim menyusi" tugmasi): kuryer qo'shish, ro'yxat, bloklash, olib tashlash.
Buyruqlar:
  ./vendor/bin/sail artisan test --filter='Courier'
  ./vendor/bin/sail artisan test
  ./vendor/bin/sail bin pint
Hammasi yashil bo'lsa, 2-faza tugadi: commit qiling:
  git add -A && git commit -m "Courier phase 2: couriers, invites, staff telegram, staff bot menu" && git push
Xato chiqsa, shu qismini chatga yuboring. Keyingi: 3-faza (buyurtma tahriri, OrderEditor).
=====================================================
DONE
