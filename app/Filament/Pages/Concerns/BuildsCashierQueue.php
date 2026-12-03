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
