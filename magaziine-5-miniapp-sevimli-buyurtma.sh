set -euo pipefail

fail() { echo "XATO: $1" >&2; echo "Hech narsa o'zgartirilmadi yoki skript to'xtadi: 5-bosqich (Mini App: sevimlilar, baho, buyurtma)" >&2; exit 1; }
has() { [ -f "$1" ] || fail "$1 topilmadi"; NEEDLE="$2" perl -0777 -e 'open my $f, "<", $ARGV[0] or exit 2; my $c = <$f>; exit(index($c, $ENV{NEEDLE}) >= 0 ? 0 : 1)' "$1" || fail "$1: kutilgan joy topilmadi (fayl boshqacha)"; }
same() { [ -f "$1" ] || fail "$1 topilmadi"; [ "$(shasum -a 256 "$1" | cut -d' ' -f1)" = "$2" ] || fail "$1 o'zgargan, ustidan yozilmaydi"; }
swap() { OLD="$2" NEW="$3" perl -0pi -e '$found ||= s/\Q$ENV{OLD}\E/$ENV{NEW}/; END { die "Anchor topilmadi\n" unless $found }' "$1" || fail "$1"; }

[ -f artisan ] && [ -f composer.json ] || fail "Skriptni loyiha ildizida yurgizing (artisan turgan papka)"

if [ -f resources/views/tma/heart.blade.php ]; then echo "5-bosqich (Mini App: sevimlilar, baho, buyurtma): allaqachon qo'llangan."; exit 0; fi

IFS= read -r -d '' OLD1 <<'EOF' || true
        $user = $request->user();

EOF
IFS= read -r -d '' NEW1 <<'EOF' || true
        $user = $request->user();
        $last = $user->orders()->latest('id')->first();

EOF
has app/Http/Controllers/Tma/CheckoutController.php "$OLD1"
IFS= read -r -d '' OLD2 <<'EOF' || true
            'phone' => $user->phone ?: $user->orders()->latest('id')->value('phone'),
EOF
IFS= read -r -d '' NEW2 <<'EOF' || true
            'phone' => $user->phone ?: $last?->phone,
            'last' => $last,
EOF
has app/Http/Controllers/Tma/CheckoutController.php "$OLD2"
[ ! -e app/Http/Controllers/Tma/FavoriteController.php ] || fail "app/Http/Controllers/Tma/FavoriteController.php allaqachon mavjud"
IFS= read -r -d '' OLD3 <<'EOF' || true
use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
EOF
IFS= read -r -d '' NEW3 <<'EOF' || true
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
EOF
has app/Http/Controllers/Tma/OrderController.php "$OLD3"
IFS= read -r -d '' OLD4 <<'EOF' || true
    }
}
EOF
IFS= read -r -d '' NEW4 <<'EOF' || true
    }

    public function reorder(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        $added = $orders->reorder($order);

        return redirect()->route('tma.cart')->with('status', $added > 0
            ? "{$added} item(s) added to your cart."
            : 'None of these items are available right now.');
    }
}
EOF
has app/Http/Controllers/Tma/OrderController.php "$OLD4"
[ ! -e app/Http/Controllers/Tma/ReviewController.php ] || fail "app/Http/Controllers/Tma/ReviewController.php allaqachon mavjud"
IFS= read -r -d '' OLD5 <<'EOF' || true
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Contracts\View\View;
EOF
IFS= read -r -d '' NEW5 <<'EOF' || true
use App\Models\Product;
use App\Models\WishlistItem;
use App\Services\CartService;
use App\Services\CommentService;
use Illuminate\Contracts\View\View;
EOF
has app/Http/Controllers/Tma/ShopController.php "$OLD5"
IFS= read -r -d '' OLD6 <<'EOF' || true
            'home' => $home,
            'deals' => $home
EOF
IFS= read -r -d '' NEW6 <<'EOF' || true
            'home' => $home,
            'favorites' => $this->favoriteIds($request),
            'deals' => $home
EOF
has app/Http/Controllers/Tma/ShopController.php "$OLD6"
IFS= read -r -d '' OLD7 <<'EOF' || true
    public function product(Product $product): View
EOF
IFS= read -r -d '' NEW7 <<'EOF' || true
    public function product(Request $request, Product $product, CommentService $comments): View
EOF
has app/Http/Controllers/Tma/ShopController.php "$OLD7"
IFS= read -r -d '' OLD8 <<'EOF' || true
        return view('tma.product', ['product' => $product]);
EOF
IFS= read -r -d '' NEW8 <<'EOF' || true
        return view('tma.product', [
            'product' => $product,
            'favorites' => $this->favoriteIds($request),
            'reviews' => $product->comments()->whereNull('parent_id')->with('user:id,name,avatar_path')->latest('id')->limit(10)->get(),
            'rated' => $comments->hasRated($request->user(), $product),
        ]);
    }

    /** @return array<int, int> */
    private function favoriteIds(Request $request): array
    {
        return WishlistItem::query()->where('user_id', $request->user()->id)->pluck('product_id')->map(fn ($id): int => (int) $id)->all();
EOF
has app/Http/Controllers/Tma/ShopController.php "$OLD8"
[ -f public/css/tma.css ] || fail "public/css/tma.css topilmadi"
IFS= read -r -d '' OLD9 <<'EOF' || true

  // Ikki marta bosilsa ikkinchi buyurtma ketmasin.
EOF
IFS= read -r -d '' NEW9 <<'EOF' || true

  // Yurakcha: sevimlilarga qo'shish yoki olib tashlash (sahifa yangilanmaydi).
  document.querySelectorAll('form[data-fav]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = form.querySelector('button');
      if (button.disabled) return;
      button.disabled = true;

      try {
        const res = await fetch(form.getAttribute('action'), {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': meta('csrf-token') },
        });
        if (res.status === 419) {
          window.location.reload();
          return;
        }
        const data = await res.json().catch(() => ({}));
        if (!res.ok || typeof data.added !== 'boolean') throw new Error(data.message || 'Something went wrong.');

        // Bitta mahsulot sahifada ikki joyda bo'lishi mumkin (aksiya va umumiy ro'yxat).
        document.querySelectorAll('form[data-fav="' + form.dataset.fav + '"] button').forEach((b) => {
          b.classList.toggle('on', data.added);
          b.setAttribute('aria-pressed', String(data.added));
          b.querySelector('i').className = 'bi ' + (data.added ? 'bi-heart-fill' : 'bi-heart');
        });
        say(data.message);
        haptic('success');
      } catch (e) {
        say(e.message, true);
        haptic('error');
      } finally {
        button.disabled = false;
      }
    });
  });

  // Ikki marta bosilsa ikkinchi buyurtma ketmasin.
EOF
has public/js/pages/tma.js "$OLD9"
IFS= read -r -d '' OLD10 <<'EOF' || true
        @endif
        <a href="{{ route('tma.products.show', $product->slug) }}" class="thumb">
EOF
IFS= read -r -d '' NEW10 <<'EOF' || true
        @endif
        @include('tma.heart', ['product' => $product])
        <a href="{{ route('tma.products.show', $product->slug) }}" class="thumb">
EOF
has resources/views/tma/card.blade.php "$OLD10"
IFS= read -r -d '' OLD11 <<'EOF' || true
        <input type="text" name="city" value="{{ old('city') }}" maxlength="50" autocomplete="address-level2" required>
EOF
IFS= read -r -d '' NEW11 <<'EOF' || true
        <input type="text" name="city" value="{{ old('city', $last?->delivery_city) }}" maxlength="50" autocomplete="address-level2" required>
EOF
has resources/views/tma/checkout.blade.php "$OLD11"
IFS= read -r -d '' OLD12 <<'EOF' || true
        <input type="text" name="address" value="{{ old('address', $user->address) }}" maxlength="150" autocomplete="address-line1" required>
EOF
IFS= read -r -d '' NEW12 <<'EOF' || true
        <input type="text" name="address" value="{{ old('address', $last?->delivery_street ?? $user->address) }}" maxlength="150" autocomplete="address-line1" required>
EOF
has resources/views/tma/checkout.blade.php "$OLD12"
IFS= read -r -d '' OLD13 <<'EOF' || true
        <input type="text" name="apartment" value="{{ old('apartment') }}" maxlength="50" autocomplete="address-line2">
EOF
IFS= read -r -d '' NEW13 <<'EOF' || true
        <input type="text" name="apartment" value="{{ old('apartment', $last?->delivery_apartment) }}" maxlength="50" autocomplete="address-line2">
EOF
has resources/views/tma/checkout.blade.php "$OLD13"
[ ! -e resources/views/tma/favorites.blade.php ] || fail "resources/views/tma/favorites.blade.php allaqachon mavjud"
[ ! -e resources/views/tma/heart.blade.php ] || fail "resources/views/tma/heart.blade.php allaqachon mavjud"
IFS= read -r -d '' OLD14 <<'EOF' || true
    <a href="{{ route('tma.home') }}" class="{{ request()->routeIs('tma.home', 'tma.products.show') ? 'on' : '' }}"><i class="bi bi-shop" aria-hidden="true"></i>Shop</a>
    <a href="{{ route('tma.cart') }}" class="{{ request()->routeIs('tma.cart', 'tma.checkout') ? 'on' : '' }}">
EOF
IFS= read -r -d '' NEW14 <<'EOF' || true
    <a href="{{ route('tma.home') }}" class="{{ request()->routeIs('tma.home', 'tma.products.show') ? 'on' : '' }}"><i class="bi bi-shop" aria-hidden="true"></i>Shop</a>
    <a href="{{ route('tma.favorites') }}" class="{{ request()->routeIs('tma.favorites') ? 'on' : '' }}"><i class="bi bi-heart" aria-hidden="true"></i>Favorites</a>
    <a href="{{ route('tma.cart') }}" class="{{ request()->routeIs('tma.cart', 'tma.checkout') ? 'on' : '' }}">
EOF
has resources/views/tma/nav.blade.php "$OLD14"
IFS= read -r -d '' OLD15 <<'EOF' || true

@if ($order->isCancellableByCustomer())
    <form method="POST" action="{{ route('orders.cancel', $order) }}" data-confirm="Cancel this order?">
EOF
IFS= read -r -d '' NEW15 <<'EOF' || true

<form method="POST" action="{{ route('tma.orders.reorder', $order) }}" data-once>
    @csrf
    <button type="submit" class="btn btn-soft btn-block"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Order again</button>
</form>

@if ($order->isCancellableByCustomer())
    <details class="panel edit">
        <summary>Edit delivery details</summary>
        <form method="POST" action="{{ route('orders.update', $order) }}" data-once>
            @csrf
            @method('PUT')
            <label class="field"><span>Phone</span>
                <input type="tel" name="phone" value="{{ old('phone', $order->phone) }}" minlength="7" maxlength="32" required>
            </label>
            <label class="field"><span>City</span>
                <input type="text" name="city" value="{{ old('city', $order->delivery_city) }}" maxlength="50">
            </label>
            <label class="field"><span>Street address</span>
                <input type="text" name="address" value="{{ old('address', $order->delivery_street) }}" maxlength="150">
            </label>
            <label class="field"><span>Note for the courier</span>
                <textarea name="note" rows="2" maxlength="1000">{{ old('note', $order->note) }}</textarea>
            </label>
            <button type="submit" class="btn btn-block">Save changes</button>
        </form>
    </details>

    <form method="POST" action="{{ route('orders.cancel', $order) }}" data-confirm="Cancel this order?">
EOF
has resources/views/tma/order.blade.php "$OLD15"
IFS= read -r -d '' OLD16 <<'EOF' || true
<p class="muted small">{{ $product->brand->name }}</p>
<h1>{{ $product->name }}</h1>
EOF
IFS= read -r -d '' NEW16 <<'EOF' || true
<div class="title-row">
    <div class="grow">
        <p class="muted small">
            {{ $product->brand->name }}
            @if ($product->rating_count > 0)
                &middot; <span class="stars">★ {{ number_format((float) $product->rating_avg, 1) }}</span> ({{ $product->rating_count }})
            @endif
        </p>
        <h1>{{ $product->name }}</h1>
    </div>
    @include('tma.heart', ['product' => $product])
</div>
EOF
has resources/views/tma/product.blade.php "$OLD16"
IFS= read -r -d '' OLD17 <<'EOF' || true
</form>
@endsection
EOF
IFS= read -r -d '' NEW17 <<'EOF' || true
</form>

<h2>Reviews</h2>
@unless ($rated)
    <form method="POST" action="{{ route('tma.reviews.store', $product->slug) }}" class="panel" data-once>
        @csrf
        <div class="rate" role="radiogroup" aria-label="Your rating">
            @foreach ([5, 4, 3, 2, 1] as $star)
                <input type="radio" name="rating" id="rate-{{ $star }}" value="{{ $star }}" @checked((int) old('rating') === $star) required>
                <label for="rate-{{ $star }}" aria-label="{{ $star }} stars">★</label>
            @endforeach
        </div>
        <label class="field"><span>Your review (optional)</span>
            <textarea name="body" rows="2" maxlength="2000">{{ old('body') }}</textarea>
        </label>
        <button type="submit" class="btn btn-soft btn-small">Send review</button>
    </form>
@endunless

@forelse ($reviews as $review)
    <div class="panel">
        <div class="row">
            <b>{{ $review->user?->name ?? 'Customer' }}</b>
            @if ($review->rating)
                <span class="stars">{{ str_repeat('★', $review->rating) }}</span>
            @endif
        </div>
        @if ($review->body !== '')
            <p class="muted small">{{ $review->body }}</p>
        @endif
        @if ($review->user_id === auth()->id())
            <form method="POST" action="{{ route('tma.reviews.destroy', $review) }}" data-confirm="Delete your review?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-small">Delete</button>
            </form>
        @endif
    </div>
@empty
    <p class="muted small">No reviews yet.</p>
@endforelse
@endsection
EOF
has resources/views/tma/product.blade.php "$OLD17"
IFS= read -r -d '' OLD18 <<'EOF' || true
use App\Http\Controllers\Tma\CheckoutController;
use App\Http\Controllers\Tma\OrderController;
use App\Http\Controllers\Tma\ShopController;
EOF
IFS= read -r -d '' NEW18 <<'EOF' || true
use App\Http\Controllers\Tma\CheckoutController;
use App\Http\Controllers\Tma\FavoriteController;
use App\Http\Controllers\Tma\OrderController;
use App\Http\Controllers\Tma\ReviewController;
use App\Http\Controllers\Tma\ShopController;
EOF
has routes/tma.php "$OLD18"
IFS= read -r -d '' OLD19 <<'EOF' || true
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    });
EOF
IFS= read -r -d '' NEW19 <<'EOF' || true
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/reorder', [OrderController::class, 'reorder'])->name('orders.reorder');

        Route::get('favorites', [FavoriteController::class, 'index'])->name('favorites');
        Route::post('favorites/move', [FavoriteController::class, 'moveToCart'])->name('favorites.move');

        Route::middleware('throttle:20,1,tma-reviews')->group(function () {
            Route::post('products/{product:slug}/reviews', [ReviewController::class, 'store'])->name('reviews.store');
            Route::delete('reviews/{comment}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
        });
    });
EOF
has routes/tma.php "$OLD19"
IFS= read -r -d '' OLD20 <<'EOF' || true

use App\Models\Product;
EOF
IFS= read -r -d '' NEW20 <<'EOF' || true

use App\Enums\OrderStatus;
use App\Models\Comment;
use App\Models\Order;
use App\Models\Product;
EOF
has tests/Feature/TelegramMiniAppTest.php "$OLD20"
IFS= read -r -d '' OLD21 <<'EOF' || true
    }
}
EOF
IFS= read -r -d '' NEW21 <<'EOF' || true
    }

    public function test_favorites_and_reviews_work_inside_the_mini_app(): void
    {
        $variant = ProductVariant::factory()
            ->for(Product::factory()->create(['name' => 'Kiwi', 'slug' => 'kiwi']))
            ->create(['price' => '10.00', 'discount_percentage' => null, 'stock' => 5]);
        $this->actingAs($this->user);

        $this->postJson('/wishlist/'.$variant->product_id)->assertOk()->assertJsonPath('added', true);
        $this->get('/tma/favorites')->assertOk()->assertSee('Kiwi');
        $this->post('/tma/favorites/move')->assertRedirect(route('tma.cart'));
        $this->get('/tma/favorites')->assertSee('No favorites yet.');

        $this->from('/tma/products/kiwi')->post('/tma/products/kiwi/reviews', ['rating' => 5, 'body' => 'Sweet'])
            ->assertRedirect('/tma/products/kiwi')->assertSessionHasNoErrors();
        $this->get('/tma/products/kiwi')->assertOk()->assertSee('Sweet')->assertDontSee('Send review');

        $review = Comment::query()->sole();
        $other = User::factory()->create();
        $other->forceFill(['telegram_id' => 557])->save();
        $this->actingAs($other)->delete('/tma/reviews/'.$review->id)->assertNotFound();
        $this->actingAs($this->user)->delete('/tma/reviews/'.$review->id)->assertRedirect();
        $this->assertSame(0, Comment::query()->count());
    }

    public function test_orders_can_be_repeated_and_edited(): void
    {
        $variant = ProductVariant::factory()->create(['price' => '10.00', 'discount_percentage' => null, 'stock' => 5]);
        $order = Order::query()->create([
            'user_id' => $this->user->id, 'customer_name' => 'Mini Buyer', 'status' => OrderStatus::Pending,
            'total_price' => '10.00', 'phone' => '+998901234567', 'address' => 'Old, Tashkent',
        ]);
        $order->items()->create([
            'product_variant_id' => $variant->id, 'product_name' => 'Kiwi', 'variant_name' => '1 kg',
            'price' => '10.00', 'quantity' => 1,
        ]);
        $this->actingAs($this->user);

        $this->get('/tma/orders/'.$order->id)->assertOk()->assertSee('Order again')->assertSee('Edit delivery details');
        $this->from('/tma/orders/'.$order->id)->put('/orders/'.$order->id, ['phone' => '+998 93 111 22 33'])
            ->assertRedirect('/tma/orders/'.$order->id);
        $this->assertSame('+998 93 111 22 33', $order->refresh()->phone);

        $this->post('/tma/orders/'.$order->id.'/reorder')->assertRedirect(route('tma.cart'));
        $this->getJson('/cart/summary')->assertJsonPath('cart.count', 1);
    }
}
EOF
has tests/Feature/TelegramMiniAppTest.php "$OLD21"

swap app/Http/Controllers/Tma/CheckoutController.php "$OLD1" "$NEW1"
swap app/Http/Controllers/Tma/CheckoutController.php "$OLD2" "$NEW2"
mkdir -p app/Http/Controllers/Tma
cat > app/Http/Controllers/Tma/FavoriteController.php <<'EOF'
<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CartService;
use App\Services\WishlistService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** Sevimlilar (saytdagi va botdagi bilan bitta ro'yxat). */
class FavoriteController extends Controller
{
    public function index(WishlistService $wishlist): View
    {
        $favorites = $wishlist->summary();

        return view('tma.favorites', [
            'items' => $favorites['items'],
            'slugs' => Product::query()->whereIn('id', array_column($favorites['items'], 'id'))->pluck('slug', 'id'),
        ]);
    }

    public function moveToCart(WishlistService $wishlist, CartService $cart): RedirectResponse
    {
        $moved = $wishlist->moveAllToCart($cart);

        return redirect()->route('tma.cart')->with('status', $moved === 1 ? '1 item moved to cart' : "{$moved} items moved to cart");
    }
}
EOF

swap app/Http/Controllers/Tma/OrderController.php "$OLD3" "$NEW3"
swap app/Http/Controllers/Tma/OrderController.php "$OLD4" "$NEW4"
mkdir -p app/Http/Controllers/Tma
cat > app/Http/Controllers/Tma/ReviewController.php <<'EOF'
<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Product;
use App\Services\CommentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function __construct(private CommentService $comments) {}

    public function store(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isVisible(), 404);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['nullable', 'string', 'max:'.CommentService::MAX_LENGTH],
        ]);

        try {
            $this->comments->add($request->user(), $product, (string) ($data['body'] ?? ''), (int) $data['rating']);
        } catch (DomainException $e) {
            return back()->withErrors(['rating' => $e->getMessage()]);
        }

        return back()->with('status', 'Thank you for your review!');
    }

    public function destroy(Request $request, Comment $comment): RedirectResponse
    {
        abort_unless($comment->user_id === $request->user()->id, 404);

        $this->comments->delete($comment);

        return back()->with('status', 'Review deleted.');
    }
}
EOF

swap app/Http/Controllers/Tma/ShopController.php "$OLD5" "$NEW5"
swap app/Http/Controllers/Tma/ShopController.php "$OLD6" "$NEW6"
swap app/Http/Controllers/Tma/ShopController.php "$OLD7" "$NEW7"
swap app/Http/Controllers/Tma/ShopController.php "$OLD8" "$NEW8"
cat >> public/css/tma.css <<'EOF'

/* Sevimlilar, baholar, tahrirlash */
.heart { position: absolute; top: .9rem; right: .9rem; z-index: 2; margin: 0; }
.heart button { display: flex; align-items: center; justify-content: center; width: 2.1rem; height: 2.1rem; padding: 0; border-radius: 50%; border: 1px solid var(--line); background: rgb(var(--c-surface-carbon) / .85); color: var(--muted); font-size: 1rem; cursor: pointer; }
.heart button.on { color: #ff4d6d; border-color: #ff4d6d; }
.title-row { display: flex; align-items: flex-start; gap: .75rem; }
.title-row .grow { flex: 1; min-width: 0; }
.title-row p { margin: 0; }
.title-row .heart { position: static; }
.rate { display: flex; flex-direction: row-reverse; justify-content: flex-end; margin-bottom: .5rem; }
.rate input { position: absolute; opacity: 0; width: 1px; height: 1px; }
.rate label { padding: 0 .2rem; font-size: 1.9rem; line-height: 1.2; color: var(--star-off); cursor: pointer; }
.rate input:checked ~ label { color: #f5b301; }
.rate input:focus-visible + label { outline: 2px solid var(--accent); border-radius: .4rem; }
.edit summary { cursor: pointer; font-weight: 700; color: var(--accent-ink); }
.edit form { margin-top: .875rem; }
EOF

swap public/js/pages/tma.js "$OLD9" "$NEW9"
swap resources/views/tma/card.blade.php "$OLD10" "$NEW10"
swap resources/views/tma/checkout.blade.php "$OLD11" "$NEW11"
swap resources/views/tma/checkout.blade.php "$OLD12" "$NEW12"
swap resources/views/tma/checkout.blade.php "$OLD13" "$NEW13"
mkdir -p resources/views/tma
cat > resources/views/tma/favorites.blade.php <<'EOF'
@extends('tma.layout')

@section('title', 'Favorites')
@section('back', route('tma.home'))

@section('content')
<h1>Favorites</h1>

@if ($items === [])
    <div class="center">
        <i class="bi bi-heart empty-icon" aria-hidden="true"></i>
        <p>No favorites yet.</p>
        <a href="{{ route('tma.home') }}" class="btn">Browse products</a>
    </div>
@else
    @foreach ($items as $item)
        <div class="line">
            <div class="thumb">
                @if ($item['img'])
                    <img src="{{ $item['img'] }}" alt="{{ $item['name'] }}">
                @else
                    <span aria-hidden="true">🛒</span>
                @endif
            </div>
            <div class="grow">
                <a href="{{ route('tma.products.show', $slugs[$item['id']]) }}"><b>{{ $item['name'] }}</b></a>
                <div class="muted small">{{ $item['variant'] }} &middot; ${{ $item['price'] }}</div>
                <div class="stepper">
                    @if ($item['variant_id'])
                        <form method="POST" action="{{ route('cart.items.store') }}" data-ajax>
                            @csrf
                            <input type="hidden" name="variant_id" value="{{ $item['variant_id'] }}">
                            <input type="hidden" name="quantity" value="1">
                            <button type="submit" class="btn btn-small">Add to cart</button>
                        </form>
                    @else
                        <span class="muted small">Sold out</span>
                    @endif
                    <form method="POST" action="{{ route('wishlist.destroy', $item['id']) }}" data-once>
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-small">Remove</button>
                    </form>
                </div>
            </div>
        </div>
    @endforeach

    <form method="POST" action="{{ route('tma.favorites.move') }}" data-once>
        @csrf
        <button type="submit" class="btn btn-block">Move all to cart</button>
    </form>
@endif
@endsection
EOF

mkdir -p resources/views/tma
cat > resources/views/tma/heart.blade.php <<'EOF'
@php($saved = in_array($product->id, $favorites ?? [], true))
<form method="POST" action="{{ route('wishlist.toggle', $product->id) }}" class="heart" data-fav="{{ $product->id }}">
    @csrf
    <button type="submit" @class(['on' => $saved]) aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="Favorite {{ $product->name }}">
        <i class="bi {{ $saved ? 'bi-heart-fill' : 'bi-heart' }}" aria-hidden="true"></i>
    </button>
</form>
EOF

swap resources/views/tma/nav.blade.php "$OLD14" "$NEW14"
swap resources/views/tma/order.blade.php "$OLD15" "$NEW15"
swap resources/views/tma/product.blade.php "$OLD16" "$NEW16"
swap resources/views/tma/product.blade.php "$OLD17" "$NEW17"
swap routes/tma.php "$OLD18" "$NEW18"
swap routes/tma.php "$OLD19" "$NEW19"
swap tests/Feature/TelegramMiniAppTest.php "$OLD20" "$NEW20"
swap tests/Feature/TelegramMiniAppTest.php "$OLD21" "$NEW21"
echo "5-bosqich (Mini App: sevimlilar, baho, buyurtma): tayyor (16 fayl)."
