<?php

namespace App\Services\Telegram\Bot;

use App\Models\Courier;
use App\Models\User;
use App\Services\Accounts\StaffTelegramService;
use App\Services\Couriers\CourierInviteService;
use App\Services\Couriers\CourierService;
use App\Support\Money;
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
            'rate' => Money::display($courier->delivery_rate),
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
