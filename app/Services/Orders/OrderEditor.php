<?php

namespace App\Services\Orders;

use App\Enums\PaymentStatus;
use App\Events\OrderEdited;
use App\Models\Order;
use App\Models\OrderEditLog;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Reporting\AuditLogger;
use App\Support\DeliveryAddress;
use App\Support\Money;
use App\Support\OrderTotals;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Buyurtmani o'zgartirishning yagona joyi (sayt, Mini App, bot va admin panel shu orqali).
 * Hammasi bitta tranzaksiyada: buyurtma qatoriga qulf, ombor qoldig'i, jami summa, tahrir tarixi.
 *
 * Mijoz faqat o'z buyurtmasini va faqat kuryer olguncha (OrderStatus::isCustomerEditable) o'zgartiradi.
 * Xodim (admin, moderator, operator) yakunlanmagan istalgan buyurtmani o'zgartiradi.
 * Eslatma: jami summa har safar qoida bo'yicha qayta hisoblanadi; xodim qo'lda qo'ygan yetkazish haqi
 * keyingi mahsulot o'zgarishida qoidaga qaytadi.
 */
class OrderEditor
{
    public const CUSTOMER = 'customer';

    public const STAFF = 'staff';

    /** So'rov maydoni => orders ustuni. */
    private const DETAIL_COLUMNS = [
        'name' => 'customer_name',
        'phone' => 'phone',
        'note' => 'note',
        'delivery_method' => 'delivery_method',
        'payment_method' => 'payment_method',
        'city' => 'delivery_city',
        'address' => 'delivery_street',
        'house_number' => 'delivery_house_number',
        'apartment' => 'delivery_apartment',
        'entrance' => 'delivery_entrance',
        'floor' => 'delivery_floor',
        'district' => 'delivery_district',
        'region' => 'delivery_region',
        'postcode' => 'delivery_postcode',
        'delivery_lat' => 'delivery_lat',
        'delivery_lng' => 'delivery_lng',
    ];

    /** Faqat xodim o'zgartiradigan maydonlar. */
    private const STAFF_ONLY = ['district', 'region', 'postcode', 'delivery_lat', 'delivery_lng', 'delivery_fee'];

    /** O'zgarsa "address" matni qayta quriladigan ustunlar. */
    private const ADDRESS_COLUMNS = [
        'delivery_street', 'delivery_city', 'delivery_house_number', 'delivery_apartment',
        'delivery_entrance', 'delivery_floor', 'delivery_district',
    ];

    /** mutate() ichida o'rnatiladi: jami summa qayta hisoblansinmi va qo'lda belgilangan yetkazish haqi (sent). */
    private bool $reprice = true;

    private ?int $feeOverride = null;

    public function __construct(private CartService $cart, private AuditLogger $audit) {}

    /** $quantity = 0 bo'lsa qator o'chiriladi (oxirgi qatorni o'chirib bo'lmaydi: buyurtmani bekor qiling). */
    public function setQuantity(Order $order, int $itemId, int $quantity, ?User $actor = null, string $by = self::CUSTOMER, ?string $reason = null): Order
    {
        return $this->mutate($order, $actor, $by, $reason, function (Order $locked) use ($itemId, $quantity): array {
            $item = $locked->items()->whereKey($itemId)->lockForUpdate()->first();

            if (! $item) {
                throw ValidationException::withMessages(['item' => __('This item is not in the order.')]);
            }

            return [$this->changeQuantity($locked, $item, max(0, min(CartService::MAX_QTY, $quantity)))];
        });
    }

    public function removeItem(Order $order, int $itemId, ?User $actor = null, string $by = self::CUSTOMER, ?string $reason = null): Order
    {
        return $this->setQuantity($order, $itemId, 0, $actor, $by, $reason);
    }

    /** Shu variant buyurtmada bo'lsa soni oshadi (eski narx saqlanadi), bo'lmasa yangi qator joriy narxda qo'shiladi. */
    public function addItem(Order $order, int $variantId, int $quantity = 1, ?User $actor = null, string $by = self::CUSTOMER, ?string $reason = null): Order
    {
        return $this->mutate($order, $actor, $by, $reason, fn (Order $locked): array => [$this->addLine($locked, $variantId, $quantity)]);
    }

    /** Mijozning savatidagi hamma mahsulot shu buyurtmaga qo'shiladi va savat tozalanadi. */
    public function addCartItems(Order $order, User $user): Order
    {
        if (auth()->id() !== $user->id) {
            throw new AuthorizationException(__('The cart belongs to another user.'));
        }

        return $this->mutate($order, $user, self::CUSTOMER, null, function (Order $locked): array {
            $lines = $this->cart->summary()['items'];

            if ($lines === []) {
                throw ValidationException::withMessages(['cart' => __('Your cart is empty.')]);
            }

            $ops = [];
            foreach ($lines as $line) {
                $ops[] = $this->addLine($locked, (int) $line['id'], (int) $line['qty']);
            }

            $this->cart->clear();

            return $ops;
        });
    }

    /**
     * Qabul qiluvchi, telefon, manzil, usullar va izohni o'zgartiradi (faqat berilgan maydonlar o'zgaradi).
     * Mijoz shahar yoki ko'chani o'zgartirsa xaritadagi pin va tafsilotlar tashlab yuboriladi;
     * geocoding.require_pin yoqilgan bo'lsa mijoz manzilni umuman o'zgartira olmaydi.
     * Xodim pin (delivery_lat, delivery_lng) va yetkazish haqini (delivery_fee) o'zi boshqaradi.
     *
     * @param  array<string, mixed>  $input
     */
    public function updateDetails(Order $order, array $input, ?User $actor = null, string $by = self::CUSTOMER, ?string $reason = null): Order
    {
        $input = array_intersect_key($input, array_flip([...array_keys(self::DETAIL_COLUMNS), 'delivery_fee']));

        if ($by !== self::STAFF) {
            $input = Arr::except($input, self::STAFF_ONLY);
        }

        foreach ($input as $key => $value) {
            if (is_string($value) && $key !== 'note') {
                $input[$key] = Str::squish($value);
            }
        }

        $data = Validator::make($input, [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'phone' => ['sometimes', 'required', 'string', 'min:7', 'max:32', 'regex:/^[0-9+()\-\s]+$/'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'delivery_method' => ['sometimes', 'required', Rule::in(array_keys(config('shop.delivery_methods')))],
            'payment_method' => ['sometimes', 'required', Rule::in(array_keys(config('shop.payment_methods')))],
            'city' => ['nullable', 'string', 'max:50', 'required_with:address'],
            'address' => ['nullable', 'string', 'max:150', 'required_with:city'],
            'house_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'apartment' => ['sometimes', 'nullable', 'string', 'max:50'],
            'entrance' => ['sometimes', 'nullable', 'string', 'max:20'],
            'floor' => ['sometimes', 'nullable', 'string', 'max:10'],
            'district' => ['sometimes', 'nullable', 'string', 'max:80'],
            'region' => ['sometimes', 'nullable', 'string', 'max:80'],
            'postcode' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\s]+$/'],
            'delivery_lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90', 'required_with:delivery_lng'],
            'delivery_lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180', 'required_with:delivery_lat'],
            'delivery_fee' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999'],
        ])->validate();

        return $this->mutate($order, $actor, $by, $reason, fn (Order $locked): array => [$this->applyDetails($locked, $data, $by)]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null o'zgarish bo'lmasa null
     */
    private function applyDetails(Order $locked, array $data, string $by): ?array
    {
        $update = [];

        foreach (self::DETAIL_COLUMNS as $key => $column) {
            if (array_key_exists($key, $data)) {
                $value = $data[$key];
                $update[$column] = is_string($value) && trim($value) === '' ? null : $value;
            }
        }

        foreach (['delivery_lat', 'delivery_lng'] as $column) {
            if (isset($update[$column])) {
                $update[$column] = round((float) $update[$column], 7);
            }
        }

        // Shahar va ko'cha faqat ikkalasi ham berilgan va haqiqatan o'zgargan bo'lsa hisobga olinadi.
        if (array_key_exists('delivery_city', $update) || array_key_exists('delivery_street', $update)) {
            $city = $update['delivery_city'] ?? null;
            $street = $update['delivery_street'] ?? null;
            $moved = filled($city) && filled($street) && ($city !== $locked->delivery_city || $street !== $locked->delivery_street);

            if (! $moved) {
                unset($update['delivery_city'], $update['delivery_street']);
            } elseif ($by === self::CUSTOMER) {
                if (config('geocoding.require_pin')) {
                    throw ValidationException::withMessages(['address' => __('To change the address, cancel this order and place it again.')]);
                }

                // Yangi manzil: eski pin va tafsilotlar yaroqsiz.
                $update = [...array_fill_keys(Order::DELIVERY_FIELDS, null), ...$update];
            }
        }

        if (array_intersect_key($update, array_flip(self::ADDRESS_COLUMNS)) !== []) {
            $final = fn (string $column): mixed => array_key_exists($column, $update) ? $update[$column] : $locked->{$column};

            if (filled($final('delivery_street')) && filled($final('delivery_city'))) {
                $update['address'] = DeliveryAddress::format([
                    'address' => $final('delivery_street'),
                    'city' => $final('delivery_city'),
                    'house_number' => $final('delivery_house_number'),
                    'apartment' => $final('delivery_apartment'),
                    'entrance' => $final('delivery_entrance'),
                    'floor' => $final('delivery_floor'),
                    'district' => $final('delivery_district'),
                ]);
            }
        }

        $fields = [];
        foreach ($update as $column => $new) {
            $old = $locked->{$column};

            if ($this->same($old, $new)) {
                unset($update[$column]);

                continue;
            }

            $fields[$column] = ['from' => $this->plain($old), 'to' => $this->plain($new)];
        }

        // Yetkazish usuli o'zgarsa yoki xodim haqni qo'lda belgilasa, jami summa qayta hisoblanadi.
        $this->reprice = array_key_exists('delivery_method', $update);
        $this->feeOverride = null;

        if (($data['delivery_fee'] ?? null) !== null) {
            $this->reprice = true;
            $this->feeOverride = Money::cents($data['delivery_fee']);
            $newFee = Money::format($this->feeOverride);

            if ($newFee !== (string) $locked->delivery_fee) {
                $fields['delivery_fee'] = ['from' => (string) $locked->delivery_fee, 'to' => $newFee];
            }
        }

        if ($fields === []) {
            return null;
        }

        if ($update !== []) {
            $locked->update($update);
        }

        return ['type' => 'details', 'fields' => $fields];
    }

    private function same(mixed $old, mixed $new): bool
    {
        if (is_numeric($old) && is_numeric($new)) {
            return abs((float) $old - (float) $new) < 0.0000001;
        }

        return (string) ($old ?? '') === (string) ($new ?? '');
    }

    private function plain(mixed $value): mixed
    {
        return is_object($value) ? (string) $value : $value;
    }

    /**
     * @param  callable(Order): list<array<string, mixed>|null>  $change  bajarilgan o'zgarishlar ro'yxatini qaytaradi
     */
    private function mutate(Order $order, ?User $actor, string $by, ?string $reason, callable $change): Order
    {
        $ops = DB::transaction(function () use ($order, $actor, $by, $reason, $change): array {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $this->guard($locked, $actor, $by);

            $this->reprice = true;
            $this->feeOverride = null;

            $before = $this->totalsOf($locked);
            $ops = array_values(array_filter($change($locked)));

            if ($ops === []) {
                return [];
            }

            if ($this->reprice) {
                $this->recalculate($locked, $this->feeOverride);
            }
            $after = $this->totalsOf($locked);

            OrderEditLog::query()->create([
                'order_id' => $locked->getKey(),
                'actor_id' => $actor?->getKey(),
                'actor_type' => $by,
                'action' => count($ops) === 1 ? (string) $ops[0]['type'] : 'items_changed',
                'changes' => ['ops' => $ops, 'totals' => ['from' => $before, 'to' => $after]],
                'reason' => $reason,
            ]);

            $this->audit->record('order.edited', $locked, $before, $after + ['by' => $by, 'reason' => $reason], $actor);

            return $ops;
        });

        $order->refresh();

        if ($ops !== []) {
            event(new OrderEdited($order, $ops, $by, $actor));
        }

        return $order;
    }

    private function guard(Order $order, ?User $actor, string $by): void
    {
        if ($by === self::STAFF) {
            if (! $actor?->isStaff()) {
                throw new AuthorizationException(__('Only staff can edit as staff.'));
            }

            if ($order->status->isFinal()) {
                throw ValidationException::withMessages(['order' => __('This order is closed and cannot be edited.')]);
            }

            return;
        }

        if (! $actor || $order->user_id !== $actor->getKey()) {
            throw new AuthorizationException(__('This order belongs to another customer.'));
        }

        if (! $order->status->isCustomerEditable()) {
            throw ValidationException::withMessages(['order' => __('This order can no longer be changed.')]);
        }
    }

    /** @return array<string, mixed>|null o'zgarish bo'lmasa null */
    private function changeQuantity(Order $locked, OrderItem $item, int $new): ?array
    {
        $old = (float) $item->quantity;

        if ($new === 0) {
            if ($locked->items()->count() <= 1) {
                throw ValidationException::withMessages(['item' => __('An order needs at least one item. Cancel the order instead.')]);
            }

            $this->releaseStock($item->product_variant_id, $old);
            $op = $this->itemOp('item_removed', $item, ['quantity' => $this->n($old)]);
            $item->delete();

            return $op;
        }

        $delta = $new - $old;

        if (abs($delta) < 0.0005) {
            return null;
        }

        if ($delta > 0) {
            $this->takeStock($item->product_variant_id, $delta, $old);
        } else {
            $this->releaseStock($item->product_variant_id, -$delta);
        }

        $item->update(['quantity' => $new]);

        return $this->itemOp('item_quantity', $item, ['from' => $this->n($old), 'to' => $new]);
    }

    /** @return array<string, mixed> */
    private function addLine(Order $locked, int $variantId, int $quantity): array
    {
        $quantity = max(1, min(CartService::MAX_QTY, $quantity));

        $existing = $locked->items()->where('product_variant_id', $variantId)->lockForUpdate()->first();

        if ($existing) {
            $new = (int) min(CartService::MAX_QTY, (float) $existing->quantity + $quantity);

            return $this->changeQuantity($locked, $existing, $new) ?? $this->itemOp('item_quantity', $existing, ['from' => $this->n((float) $existing->quantity), 'to' => $new]);
        }

        $variant = $this->takeStock($variantId, $quantity);

        $item = $locked->items()->create([
            'product_variant_id' => $variant->id,
            'product_name' => $variant->product->name,
            'variant_name' => $variant->name,
            'price' => Money::format(Money::cents($variant->final_price)),
            'quantity' => $quantity,
        ]);

        return $this->itemOp('item_added', $item, ['quantity' => $quantity]);
    }

    /** Ombordan olish: faqat sotuvdagi variant va yetarli qoldiq bo'lsa. $already shu buyurtmada allaqachon band qilingan miqdor. */
    private function takeStock(?int $variantId, float $quantity, float $already = 0.0): ProductVariant
    {
        $variant = $variantId ? $this->availableVariant($variantId) : null;

        if (! $variant) {
            throw ValidationException::withMessages(['variant_id' => __('This product is no longer available.')]);
        }

        $updated = ProductVariant::query()
            ->whereKey($variant->id)
            ->where('stock', '>=', $quantity)
            ->decrement('stock', $quantity);

        if ($updated === 0) {
            $max = (int) floor($already + (float) $variant->stock);

            throw ValidationException::withMessages([
                'quantity' => $max > 0 ? __('Only :count in stock.', ['count' => $max]) : __('Sorry, this item is out of stock.'),
            ]);
        }

        return $variant;
    }

    private function releaseStock(?int $variantId, float $quantity): void
    {
        if ($variantId && $quantity > 0) {
            ProductVariant::query()->whereKey($variantId)->increment('stock', $quantity);
        }
    }

    private function availableVariant(int $variantId): ?ProductVariant
    {
        return ProductVariant::query()
            ->with('product')
            ->whereKey($variantId)
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->active())
            ->first();
    }

    /** Jami summa: mavjud bo'lmagan (kuryer belgilagan) qatorlar hisobga olinmaydi. */
    private function recalculate(Order $locked, ?int $feeOverrideCents = null): void
    {
        $subtotal = 0;

        foreach ($locked->items()->get() as $item) {
            if (! $item->is_unavailable) {
                $subtotal += (int) round(Money::cents($item->price) * (float) $item->quantity);
            }
        }

        $totals = OrderTotals::for($subtotal, $locked->delivery_method, Money::cents($locked->delivery_fee), $feeOverrideCents);

        $update = [
            'subtotal' => Money::format($totals['subtotal']),
            'tax' => Money::format($totals['tax']),
            'delivery_fee' => Money::format($totals['fee']),
            'total_price' => Money::format($totals['total']),
        ];

        // Pul hali olinmagan bo'lsa, kuryer olishi kerak summa ham yangilanadi.
        if ($locked->payment_status === PaymentStatus::Unpaid) {
            $update['cash_due'] = Money::format($totals['total']);
        }

        $locked->update($update);
    }

    /** @return array{subtotal: string, delivery_fee: string, total_price: string} */
    private function totalsOf(Order $order): array
    {
        return [
            'subtotal' => (string) $order->subtotal,
            'delivery_fee' => (string) $order->delivery_fee,
            'total_price' => (string) $order->total_price,
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function itemOp(string $type, OrderItem $item, array $extra): array
    {
        return [
            'type' => $type,
            'item_id' => $item->id,
            'name' => $item->product_name,
            'variant' => $item->variant_name,
            'price' => (string) $item->price,
        ] + $extra;
    }

    /** 2.000 -> 2, 1.5 -> 1.5 */
    private function n(float $value): int|float
    {
        return floor($value) === $value ? (int) $value : round($value, 3);
    }
}
