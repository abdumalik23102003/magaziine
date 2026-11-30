<?php

namespace App\Services\Telegram\Bot;

use App\Models\Order;
use App\Services\OrderService;

/** Buyurtmalar: ro'yxat, tafsilot, bekor qilish, qayta buyurtma, ma'lumotni o'zgartirish. */
class OrderScreen
{
    private const PER_PAGE = 5;

    private const EDITABLE = ['phone', 'address', 'note'];

    public function __construct(private OrderService $orders) {}

    public function index(BotContext $c, int $page): void
    {
        $total = $c->user->orders()->count();

        if ($total === 0) {
            $c->show($c->t('orders.empty'), [[$c->button($c->t('menu.catalog'), 'cat')]]);

            return;
        }

        $pages = (int) ceil($total / self::PER_PAGE);
        $page = min($page, $pages);

        $rows = $c->user->orders()->latest('id')->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE)->get()
            ->map(fn (Order $order) => [$c->button(
                "{$order->number} · \${$order->total_price} · ".$c->t('status.'.$order->status->value),
                'o:'.$order->id,
            )])
            ->all();

        if ($pages > 1) {
            $rows[] = array_values(array_filter([
                $page > 1 ? $c->button('◀️', 'orders:'.($page - 1)) : null,
                $c->button("{$page}/{$pages}", "orders:{$page}"),
                $page < $pages ? $c->button('▶️', 'orders:'.($page + 1)) : null,
            ]));
        }

        if ($app = $c->appRow('orders')) {
            $rows[] = $app;
        }

        $c->show($c->t('orders.title'), $rows);
    }

    public function show(BotContext $c, int $id): void
    {
        $order = $this->own($c, $id);
        if (! $order) {
            return;
        }

        $lines = [
            "<b>{$order->number}</b> — ".$c->t('status.'.$order->status->value),
            $order->created_at->setTimezone((string) config('support.hours.timezone', 'Asia/Tashkent'))->format('d.m.Y H:i'),
            '',
        ];
        foreach ($order->items()->get() as $item) {
            $lines[] = '• '.e($item->product_name).' ('.e((string) $item->variant_name).') × '.(int) $item->quantity
                .' = $'.number_format((float) $item->price * (float) $item->quantity, 2, '.', '');
        }
        $lines[] = '';
        $lines[] = $c->t('cart.subtotal', ['amount' => $order->subtotal]);
        $lines[] = $c->t('orders.fee', ['amount' => $order->delivery_fee]);
        $lines[] = $c->t('cart.total', ['amount' => $order->total_price]);
        $lines[] = '';
        $lines[] = '👤 '.e((string) $order->customer_name);
        $lines[] = '📱 '.e((string) $order->phone);
        $lines[] = '📍 '.e((string) $order->address);
        if ($order->delivery_method) {
            $lines[] = '🚚 '.e(Labels::delivery($order->delivery_method));
        }
        if ($order->payment_method) {
            $lines[] = '💳 '.e(Labels::payment($order->payment_method));
        }
        if ($order->note) {
            $lines[] = '📝 '.e($order->note);
        }

        $rows = [];
        if ($order->isCancellableByCustomer()) {
            $rows[] = array_map(fn (string $field) => $c->button($c->t('orders.edit.'.$field), "oe:{$order->id}:{$field}"), self::EDITABLE);
            $rows[] = [$c->button($c->t('orders.cancel'), 'oc:'.$order->id)];
        }
        $rows[] = [$c->button($c->t('orders.reorder'), 'or:'.$order->id), $c->button($c->t('back'), 'orders:1')];
        if ($app = $c->appRow('orders/'.$order->id)) {
            $rows[] = $app;
        }

        $c->show(implode("\n", $lines), $rows);
    }

    public function askCancel(BotContext $c, int $id): void
    {
        $order = $this->own($c, $id);
        if ($order) {
            $c->show($c->t('orders.confirm_cancel', ['number' => $order->number]), [
                [$c->button($c->t('yes'), 'ocy:'.$order->id), $c->button($c->t('no'), 'o:'.$order->id)],
            ]);
        }
    }

    public function cancel(BotContext $c, int $id): void
    {
        $order = $this->own($c, $id);
        if (! $order) {
            return;
        }

        if (! $order->isCancellableByCustomer()) {
            $c->toast($c->t('orders.locked'), true);
        } else {
            $order->cancel();
            $c->toast($c->t('orders.cancelled', ['number' => $order->number]));
        }

        $this->show($c, $id);
    }

    public function reorder(BotContext $c, int $id): void
    {
        $order = $this->own($c, $id);
        if (! $order) {
            return;
        }

        $added = $this->orders->reorder($order);
        $c->toast($c->t($added > 0 ? 'orders.reordered' : 'orders.unavailable', ['count' => $added]), $added === 0);

        if ($added > 0) {
            $c->send($c->t('orders.reordered', ['count' => $added]), ['inline_keyboard' => [[$c->button($c->t('menu.cart'), 'cart')]]]);
        }
    }

    public function edit(BotContext $c, int $id, string $field): void
    {
        $order = $this->own($c, $id);
        if (! $order || ! in_array($field, self::EDITABLE, true)) {
            return;
        }

        if (! $order->isCancellableByCustomer()) {
            $c->toast($c->t('orders.locked'), true);

            return;
        }

        $c->setState(['flow' => 'order', 'order' => $order->id, 'field' => $field]);

        $rows = $field === 'phone' ? [[['text' => $c->t('share_phone'), 'request_contact' => true]]] : [];
        $c->send($c->t('orders.ask.'.$field), $c->replyKeyboard($rows));
    }

    /** @param  array<string, mixed>  $state */
    public function input(BotContext $c, array $state, string $text): void
    {
        $order = $this->own($c, (int) ($state['order'] ?? 0));
        if (! $order) {
            $c->clearState();

            return;
        }

        if (! $order->isCancellableByCustomer()) {
            $c->clearState();
            $c->send($c->t('orders.locked'), $c->mainKeyboard());

            return;
        }

        $field = (string) ($state['field'] ?? '');
        $data = [];

        if ($field === 'phone') {
            $data['phone'] = $text;
        } elseif ($field === 'note') {
            $data['note'] = $text === '-' ? null : $text;
        } else {
            [$city, $street] = array_pad(array_map('trim', explode(',', $text, 2)), 2, '');
            if ($city === '' || $street === '') {
                $c->send($c->t('orders.ask.address'));

                return;
            }
            $data = ['city' => $city, 'address' => $street];
        }

        // Xato bo'lsa ValidationException chiqadi va holat saqlanib, qayta so'raladi.
        $this->orders->updateDelivery($order, $data);

        $c->clearState();
        $c->send($c->t('saved'), $c->mainKeyboard());
        $this->show($c, $order->id);
    }

    /** Boshqa odamning buyurtmasi hech qachon ko'rinmaydi. */
    private function own(BotContext $c, int $id): ?Order
    {
        $order = $c->user->orders()->find($id);

        if (! $order) {
            $c->toast($c->t('orders.not_found'), true);
        }

        return $order;
    }
}
