<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\WishlistItem;
use App\Services\Apartments\ApartmentSelection;
use App\Services\Catalog\CommentService;
use App\Services\Orders\CartService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ShopController extends Controller
{
    private const PER_PAGE = 12;

    public function catalog(Request $request): View
    {
        $rawSearch = $request->query('q');
        $search = is_string($rawSearch) ? Str::of($rawSearch)->squish()->limit(100, '')->toString() : '';
        $discounted = $request->boolean('discounted');

        $categories = Category::query()->roots()->orderBy('name')->get(['id', 'parent_id', 'name', 'slug']);
        $category = $categories->firstWhere('slug', $request->query('category'));

        $query = Product::query()->active()->forCard()->has('activeVariants')->latest('id');

        $selection = app(ApartmentSelection::class);

        if ($request->query->has('punkt')) {
            $selection->choose($request->query('punkt'));
        }

        if ($apartment = $selection->current($request->user())) {
            $query->atApartment($apartment);
        }

        if ($category) {
            $query->whereIn('category_id', $category->branchIds());
        }

        if ($search !== '') {
            $query->where(function (Builder $where) use ($search) {
                $where->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $onSale = fn (Builder $variants) => $variants->where('discount_percentage', '>', 0);

        if ($discounted) {
            $query->whereHas('activeVariants', $onSale);
        }

        // Aksiya bloki faqat filtrsiz bosh sahifada.
        $home = ! $category && $search === '' && ! $discounted && $request->integer('page', 1) <= 1;

        return view('tma.catalog', [
            'products' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'categories' => $categories,
            'category' => $category,
            'search' => $search,
            'discounted' => $discounted,
            'home' => $home,
            'favorites' => $this->favoriteIds($request),
            'deals' => $home
                ? Product::query()->active()->forCard()->whereHas('activeVariants', $onSale)->latest('id')->limit(8)->get()
                : collect(),
        ]);
    }

    public function product(Request $request, Product $product, CommentService $comments): View
    {
        abort_unless($product->isVisible(), 404);

        $product->load(['brand', 'unit', 'images', 'activeVariants']);

        abort_if($product->activeVariants->isEmpty(), 404);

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
    }

    public function cart(CartService $cartService): View
    {
        $cart = $cartService->summary();

        return view('tma.cart', [
            'cart' => $cart,
            'slugs' => Product::query()->whereIn('id', array_column($cart['items'], 'product_id'))->pluck('slug', 'id'),
        ]);
    }
}
