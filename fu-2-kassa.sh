#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
for f in app/Filament/Pages/Cashier.php resources/views/filament/pages/cashier.blade.php resources/views/filament/cashier/card.blade.php app/Filament/Pages/Concerns/FiltersCashierOrders.php; do
  if [ ! -f "$ROOT/$f" ]; then echo "Fayl yo'q: $f"; exit 1; fi
done
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"

backup() {
  local f="$1"
  if [ -f "$ROOT/$f" ]; then
    mkdir -p "$BK/$(dirname "$f")"
    cp "$ROOT/$f" "$BK/$f"
  fi
}

# ---------------------------------------------------------------- tarjimalar (uz/ru/en)
for L in uz ru en; do mkdir -p "$ROOT/lang/$L"; backup "lang/$L/ux_cashier.php"; done

cat > "$ROOT/lang/uz/ux_cashier.php" <<'EOF'
<?php

/* Kassa terminali: "Nima qilish kerak" navbati (FAZA U, TU.2). */
return [
    'tabs' => ['queue' => 'Navbat', 'all' => 'Buyurtmalar', 'money' => 'Hisob-kitob'],
    'sound_on' => 'Tovushni yoqish',
    'sound_enabled' => 'Tovush yoqilgan',
    'queue_empty' => "Hammasi joyida: hozir bajariladigan ish yo'q.",
    'more' => "Yana :n ta buyurtma bor. «Buyurtmalar» bo'limida ko'ring.",
    'sections' => [
        'new' => ['title' => 'Yangi', 'hint' => 'Qabul qilish kerak', 'empty' => "Yangi buyurtma yo'q."],
        'cooking' => ['title' => 'Tayyorlanmoqda', 'hint' => "Yig'ib tayyor qilish kerak", 'empty' => "Hozir tayyorlanayotgan buyurtma yo'q."],
        'courier' => ['title' => 'Kuryer kerak', 'hint' => 'Kuryer biriktiring', 'empty' => "Kuryer kutayotgan buyurtma yo'q."],
        'road' => ['title' => "Yo'lda", 'hint' => 'Kuryer yetkazmoqda', 'empty' => "Yo'lda buyurtma yo'q."],
        'cash' => ['title' => 'Pul kutilmoqda', 'hint' => 'Kuryer pulni olgan, kassa tasdiqlaydi', 'empty' => "Tasdiq kutayotgan pul yo'q."],
    ],
    'main' => [
        'accept' => 'Qabul qilish',
        'start' => 'Tayyorlashni boshlash',
        'ready' => 'Tayyor',
        'assign' => 'Kuryer biriktirish',
        'call_courier' => "Kuryerga qo'ng'iroq",
        'confirm' => 'Pul olindi, tasdiqlash',
    ],
    'menu' => [
        'more' => 'Boshqa amallar',
        'view' => "Buyurtmani ko'rish",
        'call_customer' => "Mijozga qo'ng'iroq",
        'call_courier' => "Kuryerga qo'ng'iroq",
        'reassign' => 'Kuryerni almashtirish',
        'cancel' => 'Bekor qilish',
    ],
    'card' => [
        'no_courier' => "Kuryer yo'q",
        'courier_cash' => 'Kuryerda: :sum',
        'confirmed' => 'Tasdiqlangan',
        'new' => 'Yangi',
        'min' => ':n daq',
        'hour_min' => ':h soat :n daq',
        'more_items' => '+:n',
    ],
    'done' => ['advanced' => 'Buyurtma holati yangilandi', 'cancelled' => 'Buyurtma bekor qilindi'],
    'cancel' => ['heading' => 'Buyurtmani bekor qilasizmi?', 'description' => 'Tovar omborga qaytariladi. Bu amalni qaytarib bo\'lmaydi.'],
    'money' => [
        'stand_title' => 'Kuryerlar',
        'stand_hint' => "«+ Kassaga» kuryer naqd pul olib kelganda, «Qabul qilish» smenani yopganda bosiladi.",
    ],
    'all' => ['search' => 'Raqam, ism yoki telefon', 'empty' => "Buyurtma yo'q."],
];
EOF

cat > "$ROOT/lang/ru/ux_cashier.php" <<'EOF'
<?php

/* Терминал кассы: очередь «Что делать» (ФАЗА U, TU.2). */
return [
    'tabs' => ['queue' => 'Очередь', 'all' => 'Заказы', 'money' => 'Расчёты'],
    'sound_on' => 'Включить звук',
    'sound_enabled' => 'Звук включён',
    'queue_empty' => 'Всё в порядке: сейчас нет задач.',
    'more' => 'Есть ещё :n заказов. Смотрите в разделе «Заказы».',
    'sections' => [
        'new' => ['title' => 'Новые', 'hint' => 'Нужно принять', 'empty' => 'Новых заказов нет.'],
        'cooking' => ['title' => 'Готовятся', 'hint' => 'Нужно собрать', 'empty' => 'Сейчас ничего не готовится.'],
        'courier' => ['title' => 'Нужен курьер', 'hint' => 'Назначьте курьера', 'empty' => 'Нет заказов, ждущих курьера.'],
        'road' => ['title' => 'В пути', 'hint' => 'Курьер доставляет', 'empty' => 'Нет заказов в пути.'],
        'cash' => ['title' => 'Ждут деньги', 'hint' => 'Курьер принял деньги, касса подтверждает', 'empty' => 'Нет денег, ждущих подтверждения.'],
    ],
    'main' => [
        'accept' => 'Принять',
        'start' => 'Начать сборку',
        'ready' => 'Готово',
        'assign' => 'Назначить курьера',
        'call_courier' => 'Позвонить курьеру',
        'confirm' => 'Деньги получены, подтвердить',
    ],
    'menu' => [
        'more' => 'Другие действия',
        'view' => 'Открыть заказ',
        'call_customer' => 'Позвонить клиенту',
        'call_courier' => 'Позвонить курьеру',
        'reassign' => 'Сменить курьера',
        'cancel' => 'Отменить',
    ],
    'card' => [
        'no_courier' => 'Курьера нет',
        'courier_cash' => 'У курьера: :sum',
        'confirmed' => 'Подтверждено',
        'new' => 'Новый',
        'min' => ':n мин',
        'hour_min' => ':h ч :n мин',
        'more_items' => '+:n',
    ],
    'done' => ['advanced' => 'Статус заказа обновлён', 'cancelled' => 'Заказ отменён'],
    'cancel' => ['heading' => 'Отменить заказ?', 'description' => 'Товар вернётся на склад. Действие нельзя отменить.'],
    'money' => [
        'stand_title' => 'Курьеры',
        'stand_hint' => '«+ В кассу» нажимают, когда курьер принёс наличные, «Принять» — когда курьер закрыл смену.',
    ],
    'all' => ['search' => 'Номер, имя или телефон', 'empty' => 'Заказов нет.'],
];
EOF

cat > "$ROOT/lang/en/ux_cashier.php" <<'EOF'
<?php

/* Cashier terminal: the "What to do" queue (PHASE U, TU.2). */
return [
    'tabs' => ['queue' => 'Queue', 'all' => 'Orders', 'money' => 'Accounts'],
    'sound_on' => 'Turn sound on',
    'sound_enabled' => 'Sound on',
    'queue_empty' => 'All clear: nothing to do right now.',
    'more' => ':n more orders. See them under "Orders".',
    'sections' => [
        'new' => ['title' => 'New', 'hint' => 'Needs accepting', 'empty' => 'No new orders.'],
        'cooking' => ['title' => 'Preparing', 'hint' => 'Needs packing', 'empty' => 'Nothing is being prepared.'],
        'courier' => ['title' => 'Needs a courier', 'hint' => 'Assign a courier', 'empty' => 'No orders waiting for a courier.'],
        'road' => ['title' => 'On the way', 'hint' => 'Courier is delivering', 'empty' => 'No orders on the way.'],
        'cash' => ['title' => 'Awaiting cash', 'hint' => 'Courier took the cash, the cashier confirms', 'empty' => 'No cash awaiting confirmation.'],
    ],
    'main' => [
        'accept' => 'Accept',
        'start' => 'Start preparing',
        'ready' => 'Ready',
        'assign' => 'Assign courier',
        'call_courier' => 'Call courier',
        'confirm' => 'Cash received, confirm',
    ],
    'menu' => [
        'more' => 'More actions',
        'view' => 'View order',
        'call_customer' => 'Call customer',
        'call_courier' => 'Call courier',
        'reassign' => 'Change courier',
        'cancel' => 'Cancel',
    ],
    'card' => [
        'no_courier' => 'No courier',
        'courier_cash' => 'With courier: :sum',
        'confirmed' => 'Confirmed',
        'new' => 'New',
        'min' => ':n min',
        'hour_min' => ':h h :n min',
        'more_items' => '+:n',
    ],
    'done' => ['advanced' => 'Order status updated', 'cancelled' => 'Order cancelled'],
    'cancel' => ['heading' => 'Cancel this order?', 'description' => 'The stock goes back to the warehouse. This cannot be undone.'],
    'money' => [
        'stand_title' => 'Couriers',
        'stand_hint' => 'Press "+ To cash desk" when a courier brings cash, "Accept" when a courier closes the shift.',
    ],
    'all' => ['search' => 'Number, name or phone', 'empty' => 'No orders.'],
];
EOF

# ---------------------------------------------------------------- Concern: navbat
backup app/Filament/Pages/Concerns/BuildsCashierQueue.php
cat > "$ROOT/app/Filament/Pages/Concerns/BuildsCashierQueue.php" <<'EOF'
<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\CashierService;
use App\Services\OrderAssignmentService;
use App\Services\OrderStateMachine;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;

/**
 * Kassa "Nima qilish kerak" navbati: buyurtmalar ish bo'yicha 5 bo'limga bo'linadi,
 * har kartada bitta asosiy tugma va "⋯" menyusi. Holat o'zgarishi faqat OrderStateMachine orqali.
 */
trait BuildsCashierQueue
{
    /** queue (navbat) | all (qidiruv va filtr) | money (ko'rsatkich, qarz, smena qabuli). */
    public string $section = 'queue';

    public function setSection(string $section): void
    {
        $this->section = in_array($section, ['queue', 'all', 'money'], true) ? $section : 'queue';
    }

    /**
     * Har bo'lim: eng uzoq kutganlari tepada, ko'pi bilan 30 ta; total hammasining soni.
     *
     * @return array<string, array{rows: \Illuminate\Database\Eloquent\Collection<int, Order>, total: int}>
     */
    #[Computed]
    public function queue(): array
    {
        $blocks = [];

        foreach ($this->queueQueries() as $key => $apply) {
            $blocks[$key] = [
                'total' => $apply(Order::query())->count(),
                'rows' => $apply(Order::query()->with(['courier.user:id,name', 'items']))->oldest('id')->limit(30)->get(),
            ];
        }

        return $blocks;
    }

    /** @return array<string, \Closure(Builder): Builder> */
    protected function queueQueries(): array
    {
        return [
            'new' => fn (Builder $query): Builder => $query->where('status', OrderStatus::Pending->value),
            'cooking' => fn (Builder $query): Builder => $query->whereIn('status', self::statusValues([OrderStatus::Confirmed, OrderStatus::Preparing])),
            'courier' => fn (Builder $query): Builder => $query->whereIn('status', self::statusValues([OrderStatus::Ready, OrderStatus::Failed])),
            'road' => fn (Builder $query): Builder => $query->whereIn('status', self::statusValues([OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived])),
            'cash' => fn (Builder $query): Builder => $query
                ->where('status', OrderStatus::Delivered->value)
                ->where('payment_status', PaymentStatus::Collected->value),
        ];
    }

    /**
     * Kartadagi yagona asosiy tugma. type: advance | assign | call | confirm.
     *
     * @return array<string, string>|null
     */
    public function mainAction(Order $order): ?array
    {
        $status = $order->status;
        $courierPhone = $this->telHref($order->courier?->phone);

        if ($status === OrderStatus::Pending) {
            return ['type' => 'advance', 'to' => 'confirmed', 'label' => (string) __('ux_cashier.main.accept'), 'tone' => 'green'];
        }

        if ($status === OrderStatus::Confirmed) {
            return ['type' => 'advance', 'to' => 'preparing', 'label' => (string) __('ux_cashier.main.start'), 'tone' => 'blue'];
        }

        if ($status === OrderStatus::Preparing) {
            return ['type' => 'advance', 'to' => 'ready', 'label' => (string) __('ux_cashier.main.ready'), 'tone' => 'green'];
        }

        if (in_array($status, [OrderStatus::Ready, OrderStatus::Failed], true) && $this->canAssignTo($order)) {
            return ['type' => 'assign', 'label' => (string) __('ux_cashier.main.assign'), 'tone' => 'blue'];
        }

        if (in_array($status, [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived], true) && $courierPhone !== null) {
            return ['type' => 'call', 'href' => $courierPhone, 'label' => (string) __('ux_cashier.main.call_courier'), 'tone' => 'blue'];
        }

        if ($status === OrderStatus::Delivered && app(CashierService::class)->canConfirm($order)) {
            return ['type' => 'confirm', 'label' => (string) __('ux_cashier.main.confirm'), 'tone' => 'green'];
        }

        return null;
    }

    /**
     * "⋯" menyusi: ikkinchi darajali amallar. type: link (href) | action (Filament amali).
     *
     * @return list<array<string, mixed>>
     */
    public function menuItems(Order $order): array
    {
        $items = [['type' => 'link', 'label' => (string) __('ux_cashier.menu.view'), 'href' => $this->orderUrl($order)]];

        $customerPhone = $this->telHref($order->phone);
        if ($customerPhone !== null) {
            $items[] = ['type' => 'link', 'label' => (string) __('ux_cashier.menu.call_customer'), 'href' => $customerPhone];
        }

        $main = $this->mainAction($order);
        $courierPhone = $this->telHref($order->courier?->phone);
        if ($courierPhone !== null && ($main['type'] ?? null) !== 'call') {
            $items[] = ['type' => 'link', 'label' => (string) __('ux_cashier.menu.call_courier'), 'href' => $courierPhone];
        }

        if ($order->courier_id !== null && ($main['type'] ?? null) !== 'assign' && $this->canAssignTo($order)) {
            $items[] = ['type' => 'action', 'action' => 'assign', 'label' => (string) __('ux_cashier.menu.reassign'), 'danger' => false];
        }

        if (app(OrderStateMachine::class)->can($order->status, OrderStatus::Cancelled)) {
            $items[] = ['type' => 'action', 'action' => 'cancel', 'label' => (string) __('ux_cashier.menu.cancel'), 'danger' => true];
        }

        return $items;
    }

    /** Buyurtma necha daqiqadan beri kutmoqda. */
    public function waitMinutes(Order $order): int
    {
        return max(0, (int) $order->created_at?->diffInMinutes(now(), true));
    }

    public function waitText(Order $order): string
    {
        $minutes = $this->waitMinutes($order);

        return $minutes < 60
            ? (string) __('ux_cashier.card.min', ['n' => $minutes])
            : (string) __('ux_cashier.card.hour_min', ['h' => intdiv($minutes, 60), 'n' => $minutes % 60]);
    }

    /** Qabul qilish / tayyorlash / tayyor: faqat shu uch holatga o'tkaziladi (qolganlari kuryer va kassa qadamlari). */
    public function advanceAction(): Action
    {
        return Action::make('advance')
            ->action(function (array $arguments): void {
                abort_unless($this->canHandle(), 403);

                $to = OrderStatus::tryFrom((string) ($arguments['to'] ?? ''));
                abort_unless(in_array($to, [OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready], true), 422);

                $order = Order::query()->findOrFail((int) ($arguments['order'] ?? 0));

                $this->runMoney(
                    fn () => app(OrderStateMachine::class)->transition($order, $to, auth()->user(), 'staff', 'Kassa'),
                    (string) __('ux_cashier.done.advanced'),
                );
            });
    }

    public function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label((string) __('ux_cashier.menu.cancel'))
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading((string) __('ux_cashier.cancel.heading'))
            ->modalDescription((string) __('ux_cashier.cancel.description'))
            ->action(function (array $arguments): void {
                abort_unless($this->canHandle(), 403);

                $order = Order::query()->findOrFail((int) ($arguments['order'] ?? 0));

                $this->runMoney(
                    fn () => app(OrderStateMachine::class)->transition($order, OrderStatus::Cancelled, auth()->user(), 'staff', 'Kassa'),
                    (string) __('ux_cashier.done.cancelled'),
                );
            });
    }

    protected function canAssignTo(Order $order): bool
    {
        return (bool) auth()->user()?->can('assignCourier', Order::class)
            && app(OrderAssignmentService::class)->canAssign($order);
    }

    /** "tel:+998..." havolasi yoki null. */
    protected function telHref(?string $phone): ?string
    {
        $clean = preg_replace('/[^\d+]/', '', (string) $phone) ?? '';

        return $clean === '' ? null : 'tel:'.$clean;
    }

    /**
     * @param  list<OrderStatus>  $statuses
     * @return list<string>
     */
    protected static function statusValues(array $statuses): array
    {
        return array_map(fn (OrderStatus $status): string => $status->value, $statuses);
    }
}
EOF

# ---------------------------------------------------------------- uslublar
backup resources/views/filament/partials/pos-queue-styles.blade.php
cat > "$ROOT/resources/views/filament/partials/pos-queue-styles.blade.php" <<'EOF'
<style>
    .pos { --pos-menu-bg: #1b1d27; }
    html:not(.dark) .pos { --pos-menu-bg: #ffffff; }

    .pos-topbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: 1rem; }
    .pos-topbar .pos-tabs { padding: 0; margin: 0; border: 0; }
    .pos-topbar .pos-tab { min-height: 2.75rem; font-size: 1rem; }

    .pos-queue { display: flex; flex-direction: column; gap: 1rem; }
    .pos-q-head { display: flex; flex-wrap: wrap; align-items: baseline; gap: .5rem 1rem; margin-bottom: .75rem; }
    .pos-count { display: inline-block; min-width: 1.6rem; padding: .05rem .5rem; margin-left: .35rem; border-radius: .6rem; background: rgba(128, 128, 128, .2); font-size: .85rem; text-align: center; }
    .pos-q-new .pos-count, .pos-q-courier .pos-count, .pos-q-cash .pos-count { background: var(--pos-amber); color: #2b1d00; }
    .pos-q.is-empty { padding-top: .8rem; padding-bottom: .8rem; opacity: .75; }
    .pos-q.is-empty .pos-q-head { margin-bottom: .15rem; }
    .pos-q.is-empty p { margin: 0; }
    .pos-allclear { font-size: 1.1rem; }

    .pos-order.is-late { border-color: var(--pos-amber); }
    .pos-order-items { font-size: .9rem; }
    .pos-late-time { color: var(--pos-amber); font-weight: 700; }

    .pos-order-actions { align-items: stretch; flex-wrap: nowrap; }
    .pos-order-actions .pos-btn { min-height: 2.9rem; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; }
    .pos-order-main { flex: 1 1 auto; font-size: 1rem; }
    .pos-menu { position: relative; flex: none; }
    .pos-menu-btn { width: 2.9rem; padding: 0; font-size: 1.3rem; line-height: 1; }
    .pos-menu-list { position: absolute; right: 0; top: calc(100% + .3rem); z-index: 40; min-width: 15rem; padding: .35rem; border-radius: .8rem; border: 1px solid var(--pos-line); background: var(--pos-menu-bg); box-shadow: 0 .75rem 2rem rgba(0, 0, 0, .35); }
    .pos-menu-item { display: flex; align-items: center; width: 100%; min-height: 2.75rem; padding: .5rem .75rem; border: 0; border-radius: .6rem; background: transparent; color: inherit; font: inherit; text-align: left; text-decoration: none; cursor: pointer; }
    .pos-menu-item:hover { background: var(--pos-card); }
    .pos-menu-item.is-danger { color: var(--pos-red); }
</style>
EOF

# ---------------------------------------------------------------- Blade: karta
backup resources/views/filament/cashier/card.blade.php
cat > "$ROOT/resources/views/filament/cashier/card.blade.php" <<'EOF'
@php
    $color = $order->status->getColor();
    $main = $this->mainAction($order);
    $menu = $this->menuItems($order);
    $minutes = $this->waitMinutes($order);
    $late = $minutes >= 15 && in_array($order->status, [\App\Enums\OrderStatus::Pending, \App\Enums\OrderStatus::Confirmed, \App\Enums\OrderStatus::Preparing, \App\Enums\OrderStatus::Ready], true);
    $names = $order->items->take(2)->map(fn ($item): string => $item->product_name.' ×'.((float) $item->quantity))->implode(', ');
    $rest = max(0, $order->items->count() - 2);
@endphp
<div class="pos-order pos-tone-{{ $color }} {{ $fresh ? 'is-fresh' : '' }} {{ $late ? 'is-late' : '' }}" wire:key="order-{{ $order->id }}" @if ($fresh) wire:mouseenter="markSeen({{ $order->id }})" @endif>
    <div class="pos-order-head">
        <a href="{{ $this->orderUrl($order) }}" class="pos-order-no">{{ $order->number }}</a>
        <span class="pos-order-badges">
            @if ($fresh) <x-filament::badge color="danger" size="sm">{{ __('ux_cashier.card.new') }}</x-filament::badge> @endif
            <x-filament::badge :color="$color" size="sm">{{ $order->status->getLabel() }}</x-filament::badge>
        </span>
    </div>

    <div class="pos-order-line">
        <span>{{ $order->customer_name }}</span>
        @if ($order->phone) <a href="tel:{{ $order->phone }}" class="pos-muted">{{ $order->phone }}</a> @endif
    </div>

    <div class="pos-order-line pos-muted">
        <span>{{ $order->courier?->user?->name ?? __('ux_cashier.card.no_courier') }}</span>
        <span class="{{ $late ? 'pos-late-time' : '' }}">
            {{ $order->created_at?->copy()->timezone(\App\Support\LocalDay::timezone())->format('H:i') }} · {{ $this->waitText($order) }}
        </span>
    </div>

    @if ($names !== '')
        <div class="pos-order-items pos-muted">{{ $names }}@if ($rest > 0) {{ __('ux_cashier.card.more_items', ['n' => $rest]) }}@endif</div>
    @endif

    <div class="pos-order-sum">
        <strong>{{ \App\Support\CourierText::money($order->total_price) }}</strong>
        @if ($order->payment_status === \App\Enums\PaymentStatus::Collected)
            <x-filament::badge color="warning" size="sm">{{ __('ux_cashier.card.courier_cash', ['sum' => \App\Support\CourierText::money($order->collected_amount)]) }}</x-filament::badge>
        @elseif ($order->payment_status === \App\Enums\PaymentStatus::Confirmed)
            <x-filament::badge color="success" size="sm">{{ __('ux_cashier.card.confirmed') }}</x-filament::badge>
        @endif
    </div>

    <div class="pos-order-actions">
        @if ($main === null)
            <a href="{{ $this->orderUrl($order) }}" class="pos-btn pos-btn-ghost pos-order-main">{{ __('ux_cashier.menu.view') }}</a>
        @elseif ($main['type'] === 'call')
            <a href="{{ $main['href'] }}" class="pos-btn pos-btn-blue pos-order-main">📞 {{ $main['label'] }}</a>
        @elseif ($main['type'] === 'advance')
            <button type="button" class="pos-btn pos-btn-{{ $main['tone'] }} pos-order-main" wire:loading.attr="disabled"
                wire:click="mountAction('advance', { order: {{ $order->id }}, to: '{{ $main['to'] }}' })">{{ $main['label'] }}</button>
        @elseif ($main['type'] === 'assign')
            <button type="button" class="pos-btn pos-btn-{{ $main['tone'] }} pos-order-main"
                wire:click="mountAction('assign', { order: {{ $order->id }} })">{{ $main['label'] }}</button>
        @elseif ($main['type'] === 'confirm')
            <button type="button" class="pos-btn pos-btn-{{ $main['tone'] }} pos-order-main"
                wire:click="mountAction('confirm', { order: {{ $order->id }} })">✓ {{ $main['label'] }}</button>
        @endif

        <div class="pos-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
            <button type="button" class="pos-btn pos-btn-ghost pos-menu-btn" x-on:click="open = ! open" aria-label="{{ __('ux_cashier.menu.more') }}">⋯</button>
            <div class="pos-menu-list" x-show="open" x-cloak style="display: none">
                @foreach ($menu as $item)
                    @if ($item['type'] === 'link')
                        <a href="{{ $item['href'] }}" class="pos-menu-item">{{ $item['label'] }}</a>
                    @else
                        <button type="button" class="pos-menu-item {{ $item['danger'] ? 'is-danger' : '' }}" x-on:click="open = false"
                            wire:click="mountAction('{{ $item['action'] }}', { order: {{ $order->id }} })">{{ $item['label'] }}</button>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
</div>
EOF

# ---------------------------------------------------------------- Blade: navbat bo'limi
backup resources/views/filament/cashier/queue.blade.php
cat > "$ROOT/resources/views/filament/cashier/queue.blade.php" <<'EOF'
@php($blocks = $this->queue)
<div class="pos-queue">
    @if (collect($blocks)->sum('total') === 0)
        <div class="pos-panel pos-empty pos-allclear">{{ __('ux_cashier.queue_empty') }}</div>
    @endif

    @foreach ($blocks as $key => $block)
        <section class="pos-panel pos-q pos-q-{{ $key }} {{ $block['total'] === 0 ? 'is-empty' : '' }}" wire:key="q-{{ $key }}">
            <div class="pos-q-head">
                <h2 class="pos-h2">{{ __('ux_cashier.sections.'.$key.'.title') }}<span class="pos-count">{{ $block['total'] }}</span></h2>
                <span class="pos-muted">{{ __('ux_cashier.sections.'.$key.'.hint') }}</span>
            </div>

            @if ($block['total'] > 0)
                <div class="pos-orders">
                    @foreach ($block['rows'] as $order)
                        @include('filament.cashier.card', ['order' => $order, 'fresh' => in_array($order->id, $freshIds, true)])
                    @endforeach
                </div>
                @if ($block['total'] > $block['rows']->count())
                    <p class="pos-muted">{{ __('ux_cashier.more', ['n' => $block['total'] - $block['rows']->count()]) }}</p>
                @endif
            @else
                <p class="pos-muted">{{ __('ux_cashier.sections.'.$key.'.empty') }}</p>
            @endif
        </section>
    @endforeach
</div>
EOF

# ---------------------------------------------------------------- Blade: sahifa (3 tab)
backup resources/views/filament/pages/cashier.blade.php
cat > "$ROOT/resources/views/filament/pages/cashier.blade.php" <<'EOF'
<x-filament-panels::page>
    @include('filament.partials.pos-styles')
    @include('filament.partials.pos-queue-styles')

    @php
        $stats = $this->stats;
        $money = fn ($value) => \App\Support\CourierText::money($value);
        $queueTotals = collect($this->queue);
        $todo = $queueTotals['new']['total'] + $queueTotals['courier']['total'] + $queueTotals['cash']['total'];
    @endphp

    <div
        class="pos"
        x-data="{
            sound: false,
            audio: null,
            enable() {
                this.audio = new (window.AudioContext || window.webkitAudioContext)();
                this.sound = true;
                this.beep();
            },
            beep() {
                if (! this.sound || ! this.audio) return;
                const tone = this.audio.createOscillator();
                const volume = this.audio.createGain();
                tone.frequency.value = 880;
                volume.gain.value = 0.15;
                tone.connect(volume);
                volume.connect(this.audio.destination);
                tone.start();
                tone.stop(this.audio.currentTime + 0.35);
            },
        }"
        x-on:cashier-new-orders.window="beep()"
        x-init="window.__posLive && window.__posLive(); window.__posLive = window.MagLive ? MagLive.private('orders.staff', { '*': () => { clearTimeout(window.__posT); window.__posT = setTimeout(() => $wire.refreshOrders(), 300); } }) : null"
        wire:poll.{{ \App\Support\Live::enabled() ? '60s' : '10s' }}="refreshOrders"
    >
        <div class="pos-topbar">
            <div class="pos-tabs">
                <button type="button" wire:click="setSection('queue')" class="pos-tab {{ $section === 'queue' ? 'on' : '' }}">
                    <i></i> {{ __('ux_cashier.tabs.queue') }} @if ($todo > 0)<em>{{ $todo }}</em>@endif
                </button>
                <button type="button" wire:click="setSection('all')" class="pos-tab {{ $section === 'all' ? 'on' : '' }}">
                    <i></i> {{ __('ux_cashier.tabs.all') }}
                </button>
                <button type="button" wire:click="setSection('money')" class="pos-tab {{ $section === 'money' ? 'on' : '' }}">
                    <i></i> {{ __('ux_cashier.tabs.money') }} @if ($stats['to_settle'] > 0)<em>{{ $stats['to_settle'] }}</em>@endif
                </button>
            </div>
            <div class="pos-tools">
                <button type="button" class="pos-btn pos-btn-ghost" x-show="! sound" x-on:click="enable()">🔔 {{ __('ux_cashier.sound_on') }}</button>
                <span x-show="sound" style="display: none" class="pos-chip pos-chip-green">🔔 {{ __('ux_cashier.sound_enabled') }}</span>
            </div>
        </div>

        @if ($section === 'queue')
            @include('filament.cashier.queue')
        @elseif ($section === 'all')
            <div class="pos-layout">
                <div class="pos-main">
                    <section class="pos-panel">
                        <div class="pos-panel-head">
                            <h2 class="pos-h2">{{ __('ux_cashier.tabs.all') }}</h2>
                            <input type="search" class="pos-search" placeholder="{{ __('ux_cashier.all.search') }}" wire:model.live.debounce.400ms="search">
                        </div>

                        <div class="pos-filters">
                            <select class="pos-search" wire:model.live="statusFilter">
                                <option value="">Barcha holatlar</option>
                                @foreach ($this->statusOptions() as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <select class="pos-search" wire:model.live="courierFilter">
                                <option value="">Barcha kuryerlar</option>
                                <option value="none">Kuryer yo'q</option>
                                @foreach ($this->filterCouriers() as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            <input type="date" class="pos-search" wire:model.live="dateFrom" title="Sanadan">
                            <input type="date" class="pos-search" wire:model.live="dateTo" title="Sanagacha">
                            @if ($this->hasFilters())
                                <button type="button" class="pos-btn pos-btn-ghost" wire:click="clearFilters">Tozalash</button>
                            @endif
                        </div>

                        <div class="pos-orders">
                            @forelse ($this->orders as $order)
                                @include('filament.cashier.card', ['order' => $order, 'fresh' => in_array($order->id, $freshIds, true)])
                            @empty
                                <div class="pos-empty">{{ __('ux_cashier.all.empty') }}</div>
                            @endforelse
                        </div>
                    </section>
                </div>

                <aside class="pos-panel pos-feed">
                    <div class="pos-panel-head">
                        <h2 class="pos-h2">Buyurtmalar lentasi <span class="pos-live"></span></h2>
                        <span class="pos-muted">Oxirgi: {{ $this->recent->count() }}</span>
                    </div>
                    @forelse ($this->recent as $order)
                        <a href="{{ $this->orderUrl($order) }}" class="pos-feed-row" wire:key="recent-{{ $order->id }}">
                            <span>
                                <b>{{ $order->number }}</b>
                                <x-filament::badge :color="$order->status->getColor()" size="sm">{{ $order->status->getLabel() }}</x-filament::badge>
                            </span>
                            <span>{{ $money($order->total_price) }}</span>
                        </a>
                    @empty
                        <div class="pos-empty">Bugun buyurtma hali yo'q</div>
                    @endforelse
                </aside>
            </div>
        @else
            <div class="pos-stats">
                <div class="pos-stat" style="--tone: #34d399">
                    <span class="ico"><x-filament::icon icon="heroicon-o-banknotes" class="h-6 w-6" /></span>
                    <div><small>Kassadagi naqd (bugun)</small><b>{{ $money($stats['cash_today']) }}</b></div>
                </div>
                <div class="pos-stat" style="--tone: #6366f1">
                    <span class="ico"><x-filament::icon icon="heroicon-o-check-badge" class="h-6 w-6" /></span>
                    <div><small>Tasdiq kutmoqda ({{ $stats['awaiting_count'] }})</small><b>{{ $money($stats['awaiting_sum']) }}</b></div>
                </div>
                <div class="pos-stat" style="--tone: #2dd4bf">
                    <span class="ico"><x-filament::icon icon="heroicon-o-truck" class="h-6 w-6" /></span>
                    <div><small>Kuryer haqi (bugun)</small><b>{{ $money($stats['earned_today']) }}</b></div>
                </div>
                <div class="pos-stat" style="--tone: #fb7185">
                    <span class="ico"><x-filament::icon icon="heroicon-o-clock" class="h-6 w-6" /></span>
                    <div><small style="color: #fb7185">Kuryerlar qarzi</small><b style="color: #fb7185">{{ $money($stats['debt']) }}</b></div>
                </div>
                <div class="pos-stat pos-stat-status">
                    <div class="pos-status-row">
                        <span class="pos-muted">Smenadagi kuryerlar</span>
                        <span class="pos-chip {{ $stats['on_shift'] > 0 ? 'pos-chip-green' : 'pos-chip-amber' }}">
                            {{ $stats['on_shift'] }} / {{ $stats['couriers'] }}
                        </span>
                    </div>
                    <button type="button" class="pos-btn pos-btn-green pos-btn-wide" wire:click="setStand('settle')">
                        Smena qabuli{{ $stats['to_settle'] > 0 ? ' ('.$stats['to_settle'].')' : '' }}
                    </button>
                </div>
            </div>

            <section class="pos-panel">
                <div class="pos-panel-head">
                    <div>
                        <h2 class="pos-h2">{{ __('ux_cashier.money.stand_title') }}</h2>
                        <p class="pos-muted">{{ __('ux_cashier.money.stand_hint') }}</p>
                    </div>
                </div>

                <div class="pos-tabs">
                    <button type="button" wire:click="setStand('shift')" class="pos-tab {{ $stand === 'shift' ? 'on' : '' }}">
                        <i></i> Smenada <em>{{ $stats['on_shift'] }}</em>
                    </button>
                    <button type="button" wire:click="setStand('debt')" class="pos-tab {{ $stand === 'debt' ? 'on' : '' }}">
                        <i></i> Qarzdorlar
                    </button>
                    <button type="button" wire:click="setStand('settle')" class="pos-tab {{ $stand === 'settle' ? 'on' : '' }}">
                        <i></i> Smena qabuli <em>{{ $stats['to_settle'] }}</em>
                    </button>
                </div>

                @forelse ($this->standRows as $row)
                    @php($courier = $row['courier'])
                    <div class="pos-courier" wire:key="stand-{{ $stand }}-{{ $courier->id }}-{{ $row['shift']?->id }}">
                        <span class="pos-avatar">{{ mb_strtoupper(mb_substr($courier->user?->name ?? '?', 0, 1)) }}</span>
                        <div class="pos-courier-info">
                            <b>{{ $courier->user?->name ?? '#'.$courier->id }}</b>
                            <span class="pos-muted">
                                {{ $courier->phone }}
                                @if ($row['shift']) · yig'ilgan {{ $money($row['shift']->cash_collected) }} @endif
                            </span>
                        </div>
                        <div class="pos-courier-debt {{ (float) $row['debt'] > 0 ? 'pos-red' : 'pos-muted' }}">
                            <small>Qarz</small>
                            <b>{{ $money($row['debt']) }}</b>
                        </div>
                        <div class="pos-courier-actions">
                            @if ($row['shift'])
                                <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('settle', { shift: {{ $row['shift']->id }}, courier: {{ $courier->id }} })">✓ Qabul qilish</button>
                            @else
                                <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('handover', { courier: {{ $courier->id }} })">+ Kassaga</button>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="pos-empty">
                        @if ($stand === 'debt') Qarzdor kuryer yo'q.
                        @elseif ($stand === 'settle') Qabul kutayotgan smena yo'q.
                        @else Hozir smenada kuryer yo'q.
                        @endif
                    </div>
                @endforelse
            </section>
        @endif
    </div>
</x-filament-panels::page>
EOF

# ---------------------------------------------------------------- Cashier.php va eski test (anchorli, idempotent)
PL="$(mktemp)"
cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Path qw(make_path);
use File::Copy qw(copy);
use File::Basename qw(dirname);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};

my @edits = (

  ['app/Filament/Pages/Cashier.php',
   q~use App\Filament\Pages\Concerns\ConfirmsCashierPayment;~,
   q~use App\Filament\Pages\Concerns\BuildsCashierQueue;
use App\Filament\Pages\Concerns\ConfirmsCashierPayment;~],

  ['app/Filament/Pages/Cashier.php',
   q~    use ConfirmsCashierPayment;
    use FiltersCashierOrders;~,
   q~    use BuildsCashierQueue;
    use ConfirmsCashierPayment;
    use FiltersCashierOrders;~],

  ['app/Filament/Pages/Cashier.php',
   q~unset($this->orders, $this->recent, $this->counts, $this->stats, $this->standRows);~,
   q~unset($this->orders, $this->recent, $this->counts, $this->stats, $this->standRows, $this->queue);~],

  # Mavjud test: ko'rsatkich va kuryerlar endi "Hisob-kitob" tabida
  ['tests/Feature/CourierMoneyPagesTest.php',
   q~->test(Cashier::class)
            ->assertOk()
            ->assertSee('Kuryerlar qarzi')~,
   q~->test(Cashier::class)
            ->set('section', 'money')
            ->assertOk()
            ->assertSee('Kuryerlar qarzi')~],

  ['tests/Feature/CourierMoneyPagesTest.php',
   q~->assertSee('Kuryerlar stoykasi');~,
   q~->assertSee(__('ux_cashier.money.stand_title'));~],
);

my %done;
for my $e (@edits) {
  my ($file, $old, $new) = @$e;
  my $path = "$root/$file";
  die "Fayl yo'q: $file\n" unless -f $path;
  open(my $in, '<:raw', $path) or die "O'qib bo'lmadi: $file\n";
  my $txt = do { local $/; <$in> };
  close $in;
  next if index($txt, $new) >= 0;
  die "Anchor topilmadi: $file => $old\n" if index($txt, $old) < 0;
  unless ($done{$file}++) {
    make_path("$bk/" . dirname($file));
    copy($path, "$bk/$file");
  }
  my $pos = index($txt, $old);
  substr($txt, $pos, length($old), $new);
  open(my $out, '>:raw', $path) or die "Yozib bo'lmadi: $file\n";
  print $out $txt;
  close $out;
}

# docs/progress.md
my $pf = 'docs/progress.md';
if (-f "$root/$pf") {
  open(my $in, '<:raw', "$root/$pf") or die "O'qib bo'lmadi\n";
  my $txt = do { local $/; <$in> };
  close $in;
  my $new = q~| **U (kassa/kuryer UX)** | **jarayonda** | TU.1 audit (`docs/ux-audit.md`) va TU.2 kassa navbati tayyor (`fu-1-audit.sh`, `fu-2-kassa.sh`). TU.3-TU.5 keyingi |~;
  my @olds = (
    q~| **U (kassa/kuryer UX)** | **jarayonda** | TU.1 audit tayyor (`docs/ux-audit.md`, `fu-1-audit.sh`). TU.2-TU.5 keyingi |~,
    q~| **U (kassa/kuryer UX)** | **keyingi** | TZ 7-bo'lim, FAZA U (TU.1-TU.5) |~,
  );
  if (index($txt, $new) < 0) {
    for my $old (@olds) {
      my $pos = index($txt, $old);
      next if $pos < 0;
      make_path("$bk/docs");
      copy("$root/$pf", "$bk/$pf");
      substr($txt, $pos, length($old), $new);
      open(my $out, '>:raw', "$root/$pf") or die "Yozib bo'lmadi\n";
      print $out $txt;
      close $out;
      last;
    }
  }
}
print "Cashier.php, CourierMoneyPagesTest va progress.md yangilandi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

# ---------------------------------------------------------------- yangi test
backup tests/Feature/CashierQueueTest.php
cat > "$ROOT/tests/Feature/CashierQueueTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Pages\Cashier;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

/** FAZA U, TU.2: kassa "Nima qilish kerak" navbati. */
class CashierQueueTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function order(OrderStatus $status, array $extra = []): Order
    {
        return Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali Valiyev',
            'phone' => '+998901234567',
            'status' => $status,
            'total_price' => '25.00',
            'cash_due' => '25.00',
        ] + $extra);
    }

    private function cashier(): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs(User::factory()->admin()->create())->test(Cashier::class);
    }

    /** @return list<int> */
    private function ids(array $queue, string $key): array
    {
        return $queue[$key]['rows']->pluck('id')->sort()->values()->all();
    }

    public function test_orders_land_in_the_right_sections(): void
    {
        $new = $this->order(OrderStatus::Pending);
        $confirmed = $this->order(OrderStatus::Confirmed);
        $preparing = $this->order(OrderStatus::Preparing);
        $ready = $this->order(OrderStatus::Ready);
        $failed = $this->order(OrderStatus::Failed);
        $road = $this->order(OrderStatus::OnTheWay);
        $cash = $this->order(OrderStatus::Delivered, ['payment_status' => PaymentStatus::Collected, 'collected_amount' => '25.00']);
        $done = $this->order(OrderStatus::Completed);
        $cancelled = $this->order(OrderStatus::Cancelled);

        $queue = $this->cashier()->instance()->queue;

        $this->assertSame([$new->id], $this->ids($queue, 'new'));
        $this->assertSame([$confirmed->id, $preparing->id], $this->ids($queue, 'cooking'));
        $this->assertSame([$ready->id, $failed->id], $this->ids($queue, 'courier'));
        $this->assertSame([$road->id], $this->ids($queue, 'road'));
        $this->assertSame([$cash->id], $this->ids($queue, 'cash'));

        $all = collect($queue)->flatMap(fn (array $block) => $block['rows']->pluck('id'))->all();
        $this->assertNotContains($done->id, $all);
        $this->assertNotContains($cancelled->id, $all);
    }

    public function test_each_card_gets_one_main_action(): void
    {
        $page = $this->cashier()->instance();

        $this->assertSame('confirmed', $page->mainAction($this->order(OrderStatus::Pending))['to']);
        $this->assertSame('preparing', $page->mainAction($this->order(OrderStatus::Confirmed))['to']);
        $this->assertSame('ready', $page->mainAction($this->order(OrderStatus::Preparing))['to']);
        $this->assertSame('assign', $page->mainAction($this->order(OrderStatus::Ready))['type']);

        $cash = $this->order(OrderStatus::Delivered, ['payment_status' => PaymentStatus::Collected, 'collected_amount' => '25.00']);
        $this->assertSame('confirm', $page->mainAction($cash)['type']);

        $this->assertNull($page->mainAction($this->order(OrderStatus::Completed)));
    }

    public function test_road_orders_offer_a_call_to_the_courier(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $courier->forceFill(['phone' => '+998 90 111 22 33'])->save();

        $order = $this->order(OrderStatus::OnTheWay, ['courier_id' => $courier->id])->load('courier');

        $main = $this->cashier()->instance()->mainAction($order);

        $this->assertSame('call', $main['type']);
        $this->assertSame('tel:+998901112233', $main['href']);
    }

    public function test_advance_action_walks_an_order_to_ready(): void
    {
        $order = $this->order(OrderStatus::Pending);
        $page = $this->cashier();

        foreach (['confirmed', 'preparing', 'ready'] as $to) {
            $page->callAction('advance', arguments: ['order' => $order->id, 'to' => $to]);
        }

        $this->assertSame(OrderStatus::Ready, $order->refresh()->status);
    }

    public function test_cancel_action_cancels_but_not_a_delivered_order(): void
    {
        $open = $this->order(OrderStatus::Preparing);
        $delivered = $this->order(OrderStatus::Delivered, ['payment_status' => PaymentStatus::Collected, 'collected_amount' => '25.00']);
        $page = $this->cashier();

        $page->callAction('cancel', arguments: ['order' => $open->id]);
        $page->callAction('cancel', arguments: ['order' => $delivered->id]);

        $this->assertSame(OrderStatus::Cancelled, $open->refresh()->status);
        $this->assertSame(OrderStatus::Delivered, $delivered->refresh()->status);
    }

    public function test_menu_hides_cancel_for_orders_that_cannot_be_cancelled(): void
    {
        $page = $this->cashier()->instance();

        $actions = fn (Order $order): array => Arr::pluck(array_filter($page->menuItems($order), fn (array $item): bool => $item['type'] === 'action'), 'action');

        $this->assertContains('cancel', $actions($this->order(OrderStatus::Pending)));
        $this->assertNotContains('cancel', $actions($this->order(OrderStatus::Delivered)));
        $this->assertNotContains('cancel', $actions($this->order(OrderStatus::Completed)));
    }

    public function test_sections_switch_and_invalid_falls_back_to_the_queue(): void
    {
        $this->cashier()
            ->assertSet('section', 'queue')
            ->call('setSection', 'money')->assertSet('section', 'money')
            ->call('setSection', 'all')->assertSet('section', 'all')
            ->call('setSection', 'nope')->assertSet('section', 'queue');
    }

    public function test_empty_queue_explains_itself_and_pages_render(): void
    {
        $this->cashier()->assertOk()->assertSee(__('ux_cashier.queue_empty'));

        $this->order(OrderStatus::Pending);

        $this->cashier()->assertOk()
            ->assertSee(__('ux_cashier.main.accept'))
            ->assertSee('Ali Valiyev')
            ->call('setSection', 'all')->assertOk()
            ->call('setSection', 'money')->assertOk()->assertSee(__('ux_cashier.money.stand_title'));
    }

    public function test_translations_have_the_same_keys_in_all_languages(): void
    {
        $keys = fn (string $locale): array => array_keys(Arr::dot(require base_path("lang/{$locale}/ux_cashier.php")));

        $this->assertSame($keys('uz'), $keys('ru'));
        $this->assertSame($keys('uz'), $keys('en'));
    }
}
EOF

echo
echo "TU.2 tayyor (kassa navbati). Yurgizing:"
echo "  ./vendor/bin/sail artisan view:clear"
echo "  ./vendor/bin/sail artisan test --filter=CashierQueueTest"
echo "  ./vendor/bin/sail artisan test --filter=CourierMoneyPagesTest"
echo "  ./vendor/bin/sail artisan test --filter=CourierCashierPageTest"
echo "  ./vendor/bin/sail artisan test --filter=CourierCashierFiltersTest"
echo "Keyingi: TU.3 (kuryer ilovasi)."
