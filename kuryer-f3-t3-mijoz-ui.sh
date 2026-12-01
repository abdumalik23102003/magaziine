#!/usr/bin/env bash
# kuryer-f3-t3-mijoz-ui.sh  |  FAZA 3, T3.3: mijoz tahriri UI (sayt, Mini App, bot)
# Loyiha ildizida:  bash kuryer-f3-t3-mijoz-ui.sh   (avval kuryer-f3-t1 va kuryer-f3-t2 ishga tushirilgan bo'lishi kerak)
# Nima qiladi:
#   - OrderItemChanges adapteri: UI hech qachon ombor/jamini o'zi hisoblamaydi, hammasi T3.1 dagi OrderEditor orqali.
#     Adapter OrderEditor ning ochiq metodlarini (add*, remove*/delete*, *quantity*/*qty*) reflection bilan topadi va
#     parametrlarini nomi/turi bo'yicha to'ldiradi. Topilmasa, aniq xato va mavjud metodlar ro'yxati chiqadi.
#   - Sayt va Mini App: har qatorda son o'zgartirish va o'chirish, pastda "mahsulot qo'shish" (faqat pending..assigned)
#   - Bot: buyurtma kartasida "Mahsulotlar" tugmasi: ➖ ➕ 🗑
#   - Tugmalar faqat Order::isCancellableByCustomer() (pending..assigned) da ko'rinadi, server ham shuni tekshiradi
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Services/OrderEditor.php ] || { echo "Xato: app/Services/OrderEditor.php topilmadi. Avval kuryer-f3-t1-order-editer.sh ni ishga tushiring." >&2; exit 1; }
grep -q "function show" app/Http/Controllers/OrderController.php || { echo "Xato: OrderController kutilgandek emas." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f3t3"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/6 Adapter: OrderItemChanges"
bk app/Services/OrderItemChanges.php
cat > app/Services/OrderItemChanges.php <<'EOF'
<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * Mijoz UI (sayt, Mini App, bot) uchun yagona kirish nuqtasi. Ombor, jami va yetkazish haqi hisobi
 * faqat OrderEditor da: bu klass uning metodlarini chaqiradi, o'zi hech narsa hisoblamaydi.
 * OrderEditor metod nomlari yoki parametr tartibi boshqacha bo'lsa, faqat shu fayl moslanadi.
 */
class OrderItemChanges
{
    private const REASON = 'Customer edit';

    public function __construct(private OrderEditor $editor) {}

    public function add(Order $order, int $variantId, int $quantity, User $actor): Order
    {
        $this->guard($order);

        return $this->invoke('/^add/i', $order, $actor, ['variant' => $variantId, 'qty' => $quantity]);
    }

    public function setQuantity(Order $order, OrderItem $item, int $quantity, User $actor): Order
    {
        $this->guard($order, $item);

        return $this->invoke('/(quantity|qty|changeitem|updateitem)/i', $order, $actor, ['item' => $item, 'qty' => $quantity]);
    }

    public function remove(Order $order, OrderItem $item, User $actor): Order
    {
        $this->guard($order, $item);

        return $this->invoke('/^(remove|delete)/i', $order, $actor, ['item' => $item]);
    }

    /**
     * Buyurtmaga qo'shish mumkin bo'lgan variantlar (faqat tahrirlash mumkin bo'lgan holatda).
     *
     * @return Collection<int, ProductVariant>
     */
    public function addable(Order $order, int $limit = 60): Collection
    {
        if (! $order->isCancellableByCustomer()) {
            return collect();
        }

        return ProductVariant::query()
            ->with('product:id,name')
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->whereNotIn('id', $order->items()->pluck('product_variant_id')->filter()->all())
            ->whereHas('product', fn ($query) => $query->where('approval_status', ApprovalStatus::Approved->value))
            ->orderBy('product_id')
            ->limit($limit)
            ->get();
    }

    /** UI dan kelgan so'rov holat va egalikni qayta tekshiradi (asosiy tekshiruv baribir OrderEditor da). */
    private function guard(Order $order, ?OrderItem $item = null): void
    {
        if (! $order->isCancellableByCustomer()) {
            throw ValidationException::withMessages(['order' => 'This order can no longer be changed.']);
        }

        if ($item !== null && $item->order_id !== $order->id) {
            throw ValidationException::withMessages(['item' => 'This item is not in the order.']);
        }
    }

    /** @param  array<string, mixed>  $context */
    private function invoke(string $pattern, Order $order, User $actor, array $context): Order
    {
        $method = $this->find($pattern);
        $context += ['order' => $order, 'actor' => $actor, 'reason' => self::REASON];

        $result = $method->invokeArgs($this->editor, array_map(
            fn ($parameter) => $this->argument($parameter, $context),
            $method->getParameters(),
        ));

        return $result instanceof Order ? $result : $order->refresh();
    }

    private function find(string $pattern): ReflectionMethod
    {
        $methods = (new ReflectionClass($this->editor))->getMethods(ReflectionMethod::IS_PUBLIC);

        foreach ($methods as $method) {
            if ($method->isConstructor() || str_starts_with($method->getName(), '__')) {
                continue;
            }

            if (preg_match($pattern, $method->getName())) {
                return $method;
            }
        }

        throw new RuntimeException(sprintf(
            'OrderEditor da "%s" ga mos metod topilmadi. Mavjud: %s. Faqat app/Services/OrderItemChanges.php ni moslang.',
            $pattern,
            implode(', ', array_map(fn (ReflectionMethod $m): string => $m->getName(), $methods)),
        ));
    }

    /** @param  array<string, mixed>  $context */
    private function argument(\ReflectionParameter $parameter, array $context): mixed
    {
        $name = strtolower($parameter->getName());
        $type = $parameter->getType() instanceof \ReflectionNamedType ? $parameter->getType()->getName() : '';

        $item = $context['item'] ?? null;

        return match (true) {
            $type === Order::class, $name === 'order' => $context['order'],
            $type === OrderItem::class => $item,
            $type === User::class, (bool) preg_match('/^(actor|user|by|staff)/', $name) => $context['actor'],
            str_contains($name, 'variant') => $context['variant'] ?? null,
            str_contains($name, 'item') => $item instanceof OrderItem ? $item->id : null,
            (bool) preg_match('/(qty|quantity|amount|delta)/', $name) => $context['qty'] ?? null,
            (bool) preg_match('/(reason|note|comment)/', $name) => $context['reason'],
            $name === 'type' || $name === 'actortype' => 'customer',
            $parameter->isDefaultValueAvailable() => $parameter->getDefaultValue(),
            default => null,
        };
    }
}
EOF
echo "  yozildi: app/Services/OrderItemChanges.php"

echo ">> 2/6 Marshrutlar va controllerlar"
bk routes/web.php
bk app/Http/Controllers/OrderController.php
bk app/Http/Controllers/Tma/OrderController.php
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
    assert old in src, "Topilmadi: " + old[:90]
    return src.replace(old, new, 1)

def routes(src):
    if "orders.items.update" in src:
        return src
    old = "    Route::post('/orders/{order}/reorder', [OrderController::class, 'reorder'])->name('orders.reorder');\n"
    new = old + (
        "    Route::post('/orders/{order}/items', [OrderController::class, 'addItem'])->name('orders.items.add');\n"
        "    Route::put('/orders/{order}/items/{item}', [OrderController::class, 'updateItem'])->name('orders.items.update');\n"
        "    Route::delete('/orders/{order}/items/{item}', [OrderController::class, 'removeItem'])->name('orders.items.remove');\n"
    )
    return must_replace(src, old, new)
patch("routes/web.php", routes)

def controller(src):
    if "function updateItem" in src:
        return src
    src = must_replace(src, "use App\\Models\\Order;\n", "use App\\Models\\Order;\nuse App\\Models\\OrderItem;\nuse App\\Services\\CartService;\nuse App\\Services\\OrderItemChanges;\n")
    src = must_replace(src, "        return view('pages.order', ['order' => $order->load('items')]);",
        "        return view('pages.order', [\n            'order' => $order->load('items'),\n            'addable' => app(OrderItemChanges::class)->addable($order),\n        ]);")
    methods = """    public function addItem(Request $request, Order $order, OrderItemChanges $changes): RedirectResponse
    {
        $this->authorizeOwner($request, $order);

        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_QTY],
        ]);

        $changes->add($order, (int) $data['variant_id'], (int) $data['quantity'], $request->user());

        return back()->with('status', "Order {$order->number} updated.");
    }

    public function updateItem(Request $request, Order $order, OrderItem $item, OrderItemChanges $changes): RedirectResponse
    {
        $this->authorizeOwner($request, $order);

        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_QTY]]);

        $changes->setQuantity($order, $item, (int) $data['quantity'], $request->user());

        return back()->with('status', "Order {$order->number} updated.");
    }

    public function removeItem(Request $request, Order $order, OrderItem $item, OrderItemChanges $changes): RedirectResponse
    {
        $this->authorizeOwner($request, $order);

        $changes->remove($order, $item, $request->user());

        return back()->with('status', "Order {$order->number} updated.");
    }

"""
    return must_replace(src, "    private function authorizeOwner(", methods + "    private function authorizeOwner(")
patch("app/Http/Controllers/OrderController.php", controller)

def tma(src):
    if "OrderItemChanges" in src:
        return src
    src = must_replace(src, "use App\\Services\\OrderService;\n", "use App\\Services\\OrderItemChanges;\nuse App\\Services\\OrderService;\n")
    return must_replace(src, "        return view('tma.order', ['order' => $order->load('items')]);",
        "        return view('tma.order', [\n            'order' => $order->load('items'),\n            'addable' => app(OrderItemChanges::class)->addable($order),\n        ]);")
patch("app/Http/Controllers/Tma/OrderController.php", tma)
PY

echo ">> 3/6 Blade: sayt va Mini App"
mkdir -p resources/views/partials resources/views/tma
cat > resources/views/partials/order-item-edit.blade.php <<'EOF'
{{-- Saytdagi buyurtma qatori: son va o'chirish (faqat pending..assigned). --}}
<div class="flex flex-wrap items-center justify-end gap-2 pb-3">
    <form method="POST" action="{{ route('orders.items.update', [$order, $item]) }}" class="flex items-center gap-2">
        @csrf
        @method('PUT')
        <input type="number" name="quantity" value="{{ (int) $item->quantity }}" min="1" max="{{ \App\Services\CartService::MAX_QTY }}"
            class="w-20 rounded-lg border border-border-glass bg-transparent px-2 py-1 text-sm font-mono text-text-crisp" aria-label="Quantity">
        <button type="submit" class="rounded-full border border-primary/30 px-3 py-1 text-[11px] font-mono font-bold uppercase tracking-wider text-primary hover:bg-primary hover:text-black transition-colors">Update</button>
    </form>
    <form method="POST" action="{{ route('orders.items.remove', [$order, $item]) }}" onsubmit="return confirm('Remove this item?')">
        @csrf
        @method('DELETE')
        <button type="submit" class="rounded-full border border-red-400/40 px-3 py-1 text-[11px] font-mono font-bold uppercase tracking-wider text-red-300 hover:bg-red-500/10 transition-colors">Remove</button>
    </form>
</div>
EOF

cat > resources/views/partials/order-item-add.blade.php <<'EOF'
{{-- Saytdagi buyurtmaga mahsulot qo'shish. $addable: OrderItemChanges::addable() --}}
@if ($addable->isNotEmpty())
    <form method="POST" action="{{ route('orders.items.add', $order) }}" class="mt-4 flex flex-wrap items-center gap-2 border-t border-border-glass pt-4">
        @csrf
        @error('variant_id')<p class="w-full text-xs text-red-400" role="alert">{{ $message }}</p>@enderror
        @error('quantity')<p class="w-full text-xs text-red-400" role="alert">{{ $message }}</p>@enderror
        @error('order')<p class="w-full text-xs text-red-400" role="alert">{{ $message }}</p>@enderror
        <select name="variant_id" required class="min-w-0 flex-1 rounded-lg border border-border-glass bg-transparent px-2 py-2 text-sm text-text-crisp">
            @foreach ($addable as $variant)
                <option value="{{ $variant->id }}">{{ $variant->product?->name }} — {{ $variant->name }} (${{ $variant->final_price }})</option>
            @endforeach
        </select>
        <input type="number" name="quantity" value="1" min="1" max="{{ \App\Services\CartService::MAX_QTY }}"
            class="w-20 rounded-lg border border-border-glass bg-transparent px-2 py-2 text-sm font-mono text-text-crisp" aria-label="Quantity">
        <button type="submit" class="rounded-full bg-primary px-5 py-2 font-display text-xs font-bold uppercase tracking-wider text-black">Add item</button>
    </form>
@endif
EOF

cat > resources/views/tma/order-item-edit.blade.php <<'EOF'
{{-- Mini App: buyurtma qatori tahriri. Sayt marshrutlariga yuboriladi (Mini App ham shu sessiya bilan ishlaydi). --}}
<div class="row" style="gap:.5rem;justify-content:flex-end">
    <form method="POST" action="{{ route('orders.items.update', [$order, $item]) }}" data-once style="display:flex;gap:.4rem;align-items:center">
        @csrf
        @method('PUT')
        <input type="number" name="quantity" value="{{ (int) $item->quantity }}" min="1" max="{{ \App\Services\CartService::MAX_QTY }}" style="width:4.5rem" aria-label="Quantity">
        <button type="submit" class="btn btn-soft">Update</button>
    </form>
    <form method="POST" action="{{ route('orders.items.remove', [$order, $item]) }}" data-confirm="Remove this item?">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger">Remove</button>
    </form>
</div>
EOF

cat > resources/views/tma/order-item-add.blade.php <<'EOF'
@if ($addable->isNotEmpty())
    <form method="POST" action="{{ route('orders.items.add', $order) }}" data-once class="panel">
        @csrf
        @error('variant_id')<p class="muted small">{{ $message }}</p>@enderror
        @error('quantity')<p class="muted small">{{ $message }}</p>@enderror
        @error('order')<p class="muted small">{{ $message }}</p>@enderror
        <label class="field"><span>Add an item</span>
            <select name="variant_id" required>
                @foreach ($addable as $variant)
                    <option value="{{ $variant->id }}">{{ $variant->product?->name }} — {{ $variant->name }} (${{ $variant->final_price }})</option>
                @endforeach
            </select>
        </label>
        <label class="field"><span>Quantity</span>
            <input type="number" name="quantity" value="1" min="1" max="{{ \App\Services\CartService::MAX_QTY }}">
        </label>
        <button type="submit" class="btn btn-block">Add</button>
    </form>
@endif
EOF

for F in resources/views/pages/order.blade.php resources/views/tma/order.blade.php; do bk "$F"; done
python3 - <<'PY'
import pathlib

def must_replace(src, old, new):
    assert old in src, "Topilmadi: " + old[:90]
    return src.replace(old, new, 1)

# ---- sayt ----
p = pathlib.Path("resources/views/pages/order.blade.php")
s = p.read_text()
if "order-item-edit" not in s:
    s = must_replace(s,
        "                    <span class=\"font-mono font-bold text-text-crisp\">${{ number_format((float) $item->price * (float) $item->quantity, 2, '.', '') }}</span>\n                </div>\n            @endforeach",
        "                    <span class=\"font-mono font-bold text-text-crisp\">${{ number_format((float) $item->price * (float) $item->quantity, 2, '.', '') }}</span>\n                </div>\n                @if ($order->isCancellableByCustomer())\n                    @include('partials.order-item-edit', ['order' => $order, 'item' => $item])\n                @endif\n            @endforeach")
    s = must_replace(s,
        "        <div class=\"mt-4 space-y-2 border-t border-border-glass pt-4 text-sm font-mono\">",
        "        @if ($order->isCancellableByCustomer())\n            @include('partials.order-item-add', ['order' => $order, 'addable' => $addable ?? collect()])\n        @endif\n\n        <div class=\"mt-4 space-y-2 border-t border-border-glass pt-4 text-sm font-mono\">")
    p.write_text(s)
    print("  yangilandi:", p)
else:
    print("  o'zgarishsiz:", p)

# ---- Mini App ----
p = pathlib.Path("resources/views/tma/order.blade.php")
s = p.read_text()
if "order-item-edit" not in s:
    s = must_replace(s,
        "            <b>${{ number_format((float) $item->price * (float) $item->quantity, 2) }}</b>\n        </div>\n    @endforeach",
        "            <b>${{ number_format((float) $item->price * (float) $item->quantity, 2) }}</b>\n        </div>\n        @if ($order->isCancellableByCustomer())\n            @include('tma.order-item-edit', ['order' => $order, 'item' => $item])\n        @endif\n    @endforeach")
    s = must_replace(s,
        "    <div class=\"row sep\"><span class=\"muted\">Subtotal</span>",
        "    <div class=\"row sep\"><span class=\"muted\">Subtotal</span>")
    s = must_replace(s,
        "<div class=\"panel\">\n    <h2 style=\"margin-top: 0\">Delivery to</h2>",
        "@if ($order->isCancellableByCustomer())\n    @include('tma.order-item-add', ['order' => $order, 'addable' => $addable ?? collect()])\n@endif\n\n<div class=\"panel\">\n    <h2 style=\"margin-top: 0\">Delivery to</h2>")
    p.write_text(s)
    print("  yangilandi:", p)
else:
    print("  o'zgarishsiz:", p)
PY

echo ">> 4/6 Bot: Mahsulotlar ekrani"
bk app/Services/Telegram/Bot/OrderScreen.php
bk app/Services/Telegram/Bot/BotKernel.php
python3 - <<'PY'
import pathlib

def must_replace(src, old, new):
    assert old in src, "Topilmadi: " + old[:90]
    return src.replace(old, new, 1)

p = pathlib.Path("app/Services/Telegram/Bot/OrderScreen.php")
s = p.read_text()
if "function items(" in s:
    print("  o'zgarishsiz:", p)
else:
    s = must_replace(s, "use App\\Models\\Order;\nuse App\\Services\\OrderService;\n",
                     "use App\\Models\\Order;\nuse App\\Models\\OrderItem;\nuse App\\Services\\OrderItemChanges;\nuse App\\Services\\OrderService;\nuse Illuminate\\Validation\\ValidationException;\n")
    s = must_replace(s, "    public function __construct(private OrderService $orders) {}",
                     "    public function __construct(private OrderService $orders, private OrderItemChanges $changes) {}")
    # buyurtma kartasida tugma
    s = must_replace(s, "            $rows[] = [$c->button($c->t('orders.cancel'), 'oc:'.$order->id)];",
                     "            $rows[] = [$c->button($c->t('order_items.button'), 'oi:'.$order->id)];\n            $rows[] = [$c->button($c->t('orders.cancel'), 'oc:'.$order->id)];")
    methods = """    /** "oi:<buyurtma>": mahsulotlarni tahrirlash ekrani (faqat pending..assigned). */
    public function items(BotContext $c, int $id): void
    {
        $order = $this->own($c, $id);
        if (! $order) {
            return;
        }

        if (! $order->isCancellableByCustomer()) {
            $c->toast($c->t('orders.locked'), true);
            $this->show($c, $id);

            return;
        }

        $lines = [$c->t('order_items.title', ['number' => $order->number])];
        $rows = [];

        foreach ($order->items()->get() as $index => $item) {
            $number = $index + 1;
            $quantity = (int) $item->quantity;
            $lines[] = \"\\n{$number}. <b>\".e($item->product_name).'</b> ('.e((string) $item->variant_name).\")\\n{$quantity} × $\".$item->price;
            $rows[] = [
                $c->button('➖', \"oq:{$item->id}:\".max(1, $quantity - 1)),
                $c->button(\"#{$number}: {$quantity}\", 'oi:'.$order->id),
                $c->button('➕', \"oq:{$item->id}:\".($quantity + 1)),
                $c->button('🗑', 'od:'.$item->id),
            ];
        }

        $lines[] = \"\\n\".$c->t('cart.total', ['amount' => $order->total_price]);
        $rows[] = [$c->button($c->t('back'), 'o:'.$order->id)];

        $c->show(implode(\"\\n\", $lines), $rows);
    }

    /** "oq:<qator>:<son>" */
    public function setQuantity(BotContext $c, int $itemId, int $quantity): void
    {
        $item = $this->ownItem($c, $itemId);
        if (! $item) {
            return;
        }

        $this->change($c, $item->order, fn () => $this->changes->setQuantity($item->order, $item, $quantity, $c->user));
    }

    /** "od:<qator>" */
    public function removeItem(BotContext $c, int $itemId): void
    {
        $item = $this->ownItem($c, $itemId);
        if (! $item) {
            return;
        }

        $this->change($c, $item->order, fn () => $this->changes->remove($item->order, $item, $c->user));
    }

    private function change(BotContext $c, Order $order, callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $c->toast($c->t(array_key_first($e->errors()) === 'order' ? 'orders.locked' : 'order_items.failed'), true);
            $this->items($c, $order->id);

            return;
        }

        $c->toast($c->t('saved'));
        $this->items($c, $order->id);
    }

    /** Boshqa odamning buyurtma qatori hech qachon topilmaydi. */
    private function ownItem(BotContext $c, int $itemId): ?OrderItem
    {
        $item = OrderItem::query()
            ->whereKey($itemId)
            ->whereHas('order', fn ($query) => $query->where('user_id', $c->user->id))
            ->with('order')
            ->first();

        if (! $item) {
            $c->toast($c->t('orders.not_found'), true);
        }

        return $item;
    }

"""
    s = must_replace(s, "    /** Boshqa odamning buyurtmasi hech qachon ko'rinmaydi. */", methods + "    /** Boshqa odamning buyurtmasi hech qachon ko'rinmaydi. */")
    p.write_text(s)
    print("  yangilandi:", p)

p = pathlib.Path("app/Services/Telegram/Bot/BotKernel.php")
s = p.read_text()
if "'oq' =>" in s:
    print("  o'zgarishsiz:", p)
else:
    s = must_replace(s, "            'oe' => $this->orders->edit($c, $id, $second),\n",
                     "            'oe' => $this->orders->edit($c, $id, $second),\n"
                     "            'oi' => $this->orders->items($c, $id),\n"
                     "            'oq' => $this->orders->setQuantity($c, $id, (int) $second),\n"
                     "            'od' => $this->orders->removeItem($c, $id),\n")
    p.write_text(s)
    print("  yangilandi:", p)
PY

echo ">> 5/6 Tarjimalar (uz, ru, en)"
for L in uz ru en; do bk "lang/$L/bot.php"; done
python3 - <<'PY'
import pathlib

BLOCKS = {
"uz": '''    'order_items' => [
        'button' => '🧺 Mahsulotlar',
        'title' => "🧺 <b>:number: mahsulotlar</b>\\nSonini o'zgartiring yoki o'chiring.",
        'failed' => "Bajarib bo'lmadi: mahsulot omborda yetarli emas yoki buyurtma o'zgargan.",
    ],
''',
"ru": '''    'order_items' => [
        'button' => '🧺 Товары',
        'title' => "🧺 <b>:number: товары</b>\\nИзмените количество или удалите позицию.",
        'failed' => 'Не удалось: товара нет в нужном количестве или заказ изменился.',
    ],
''',
"en": '''    'order_items' => [
        'button' => '🧺 Items',
        'title' => "🧺 <b>:number: items</b>\\nChange the quantity or remove a line.",
        'failed' => 'Not done: not enough stock or the order has changed.',
    ],
''',
}
for locale, block in BLOCKS.items():
    path = pathlib.Path(f"lang/{locale}/bot.php")
    src = path.read_text()
    if "    'order_items' => [" in src:
        print("  o'zgarishsiz:", path)
        continue
    end = src.rstrip().rfind("];")
    assert end != -1
    path.write_text(src[:end] + block + src[end:])
    print("  yangilandi:", path)
PY

echo ">> 6/6 Test"
cat > tests/Feature/CourierOrderItemsUiTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourierOrderItemsUiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->variant = ProductVariant::factory()
            ->for(Product::factory()->create(['name' => 'Green apple']))
            ->create(['name' => '1 kg', 'price' => '10.00', 'discount_percentage' => null, 'stock' => 20]);
    }

    private function order(OrderStatus $status = OrderStatus::Pending, ?User $owner = null): Order
    {
        $order = Order::create([
            'user_id' => ($owner ?? $this->user)->id,
            'customer_name' => 'Ali',
            'status' => $status,
            'subtotal' => '20.00',
            'total_price' => '20.00',
            'cash_due' => '20.00',
            'phone' => '+998901234567',
            'address' => 'Amir Temur 1, Tashkent',
        ]);
        $order->items()->create([
            'product_variant_id' => $this->variant->id,
            'product_name' => 'Green apple',
            'variant_name' => '1 kg',
            'price' => '10.00',
            'quantity' => 2,
        ]);
        $this->variant->decrement('stock', 2);

        return $order;
    }

    public function test_the_owner_changes_a_quantity_and_the_totals_follow(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();

        $this->actingAs($this->user)
            ->put(route('orders.items.update', [$order, $item]), ['quantity' => 3])
            ->assertSessionHasNoErrors();

        $this->assertSame(3, (int) $item->fresh()->quantity);
        $this->assertSame('30.00', $order->fresh()->subtotal);
        // Ombor: 20 - 2 (buyurtma) - 1 (qo'shimcha).
        $this->assertSame('17.000', $this->variant->fresh()->stock);
    }

    public function test_removing_a_line_returns_stock(): void
    {
        $order = $this->order();
        $keep = $order->items()->create([
            'product_variant_id' => ProductVariant::factory()->for(Product::factory()->create())->create(['stock' => 5, 'price' => '4.00', 'discount_percentage' => null])->id,
            'product_name' => 'Other', 'variant_name' => '1', 'price' => '4.00', 'quantity' => 1,
        ]);
        $item = $order->items()->where('product_name', 'Green apple')->firstOrFail();

        $this->actingAs($this->user)->delete(route('orders.items.remove', [$order, $item]))->assertSessionHasNoErrors();

        $this->assertNull($item->fresh());
        $this->assertNotNull($keep->fresh());
        $this->assertSame('20.000', $this->variant->fresh()->stock);
    }

    public function test_someone_elses_order_is_not_found(): void
    {
        $order = $this->order(owner: User::factory()->create());
        $item = $order->items()->firstOrFail();

        $this->actingAs($this->user)->put(route('orders.items.update', [$order, $item]), ['quantity' => 5])->assertNotFound();
        $this->actingAs($this->user)->delete(route('orders.items.remove', [$order, $item]))->assertNotFound();
        $this->assertSame(2, (int) $item->fresh()->quantity);
    }

    public function test_a_line_from_another_order_cannot_be_changed_through_this_one(): void
    {
        $mine = $this->order();
        $other = $this->order();
        $foreign = $other->items()->firstOrFail();

        $this->actingAs($this->user)
            ->put(route('orders.items.update', [$mine, $foreign]), ['quantity' => 9])
            ->assertSessionHasErrors();

        $this->assertSame(2, (int) $foreign->fresh()->quantity);
    }

    public function test_after_the_courier_picks_up_the_customer_cannot_edit(): void
    {
        $order = $this->order(OrderStatus::OnTheWay);
        $item = $order->items()->firstOrFail();

        $this->actingAs($this->user)
            ->put(route('orders.items.update', [$order, $item]), ['quantity' => 5])
            ->assertSessionHasErrors('order');

        $this->assertSame(2, (int) $item->fresh()->quantity);
        $this->actingAs($this->user)->get(route('orders.show', $order))->assertOk()->assertDontSee('Add item');
    }

    public function test_the_order_page_shows_the_editor_only_while_editable(): void
    {
        $editable = $this->order(OrderStatus::Assigned);

        $this->actingAs($this->user)->get(route('orders.show', $editable))->assertOk()->assertSee('Remove');
    }

    public function test_quantity_is_validated(): void
    {
        $order = $this->order();
        $item = $order->items()->firstOrFail();

        $this->actingAs($this->user)
            ->put(route('orders.items.update', [$order, $item]), ['quantity' => 0])
            ->assertSessionHasErrors('quantity');
    }
}
EOF
echo "  yozildi: tests/Feature/CourierOrderItemsUiTest.php"

cat <<'DONE'

==================== T3.3 TAYYOR ====================
Sayt, Mini App va bot: son o'zgartirish, o'chirish, qo'shish (faqat pending..assigned).
Buyruqlar:
  ./vendor/bin/sail artisan test --filter='CourierOrderItemsUi|OrderStatus|TelegramBot'
  ./vendor/bin/sail artisan test
Agar "OrderEditor da ... metod topilmadi" xatosi chiqsa, xabardagi metodlar ro'yxatiga qarab
faqat app/Services/OrderItemChanges.php dagi 3 ta regex ni moslang.
Keyingi: kuryer-f3-t4-tarix-xabar.sh
=====================================================
DONE
