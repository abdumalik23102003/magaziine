<?php

namespace App\Services\Telegram\Bot;

use App\Models\Apartment;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Product;
use App\Models\WishlistItem;
use App\Services\Catalog\CommentService;
use App\Services\Orders\CartService;
use App\Services\Orders\WishlistService;
use App\Support\Money;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Katalog, qidiruv, mahsulot kartasi va baholar. */
class CatalogScreen
{
    private const PER_PAGE = 6;

    public function __construct(
        private CartService $cart,
        private WishlistService $wishlist,
        private CommentService $comments,
    ) {}

    public function categories(BotContext $c): void
    {
        $rows = Category::query()->roots()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Category $category) => $c->button($category->name, "c:{$category->id}:1"))
            ->chunk(2)
            ->map(fn ($chunk) => $chunk->values()->all())
            ->values()
            ->all();

        $rows[] = [$c->button($c->t('all_products'), 'c:a:1'), $c->button($c->t('deals'), 'c:d:1')];
        if ($app = $c->appRow()) {
            $rows[] = $app;
        }

        $c->show($c->t('choose_category'), $rows);
    }

    /** $filter: "a" hammasi, "d" chegirmalar, "s" qidiruv, raqam = kategoriya. */
    public function products(BotContext $c, string $filter, int $page): void
    {
        $query = Product::query()->active()->forCard()->has('activeVariants')->latest('id');
        $title = $c->t('all_products');

        if ($c->user->apartment_id && ($point = Apartment::query()->find($c->user->apartment_id))) {
            $query->atApartment($point);
        }

        if ($filter === 'd') {
            $query->whereHas('activeVariants', fn (Builder $q) => $q->where('discount_percentage', '>', 0));
            $title = $c->t('deals');
        } elseif ($filter === 's') {
            $search = (string) ($c->state()['query'] ?? '');
            if ($search === '') {
                $this->askSearch($c);

                return;
            }
            $query->where(fn (Builder $q) => $q->where('name', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%"));
            $title = $c->t('search_results', ['query' => e($search)]);
        } elseif (ctype_digit($filter)) {
            $category = Category::query()->find((int) $filter);
            if (! $category) {
                $this->categories($c);

                return;
            }
            $query->whereIn('category_id', $category->branchIds());
            $title = e($category->name);
        }

        $total = (clone $query)->count();
        if ($total === 0) {
            $c->show($c->t('nothing_found'), [[$c->button($c->t('menu.catalog'), 'cat')]]);

            return;
        }

        $pages = (int) ceil($total / self::PER_PAGE);
        $page = min($page, $pages);

        $rows = $query->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE)->get()
            ->map(function (Product $product) use ($c) {
                $variant = $product->cardVariant();

                return [$c->button($product->name.' — '.Money::display($variant->final_price).($variant->has_discount ? ' 🔥' : ''), 'p:'.$product->id)];
            })
            ->all();

        if ($pages > 1) {
            $rows[] = array_values(array_filter([
                $page > 1 ? $c->button('◀️', "c:{$filter}:".($page - 1)) : null,
                $c->button("{$page}/{$pages}", "c:{$filter}:{$page}"),
                $page < $pages ? $c->button('▶️', "c:{$filter}:".($page + 1)) : null,
            ]));
        }

        $rows[] = [$c->button($c->t('back_categories'), 'cat'), $c->button($c->t('menu.cart'), 'cart')];

        $c->show("<b>{$title}</b>", $rows);
    }

    public function askSearch(BotContext $c): void
    {
        $c->setState(['flow' => 'search']);
        $c->send($c->t('ask_search'));
    }

    public function search(BotContext $c, string $text): void
    {
        $c->setState(['flow' => 'search', 'query' => Str::of($text)->squish()->limit(60, '')->toString()]);
        $this->products($c, 's', 1);
    }

    public function product(BotContext $c, int $id): void
    {
        $product = $this->visible($c, $id);
        if (! $product) {
            return;
        }

        $lines = ['<b>'.e($product->name).'</b>'];
        if ($product->brand) {
            $lines[] = e($product->brand->name);
        }
        if ($product->rating_count > 0) {
            $lines[] = '⭐ '.number_format((float) $product->rating_avg, 1)." ({$product->rating_count})";
        }
        if ($product->description) {
            $lines[] = '';
            $lines[] = e(Str::limit($product->description, 500));
        }
        $lines[] = '';
        foreach ($product->activeVariants->sortBy(fn ($v) => (float) $v->final_price) as $variant) {
            $lines[] = e($variant->name).' — <b>'.Money::display($variant->final_price).'</b>'
                .($variant->has_discount ? ' <s>'.Money::display($variant->price).'</s>' : '');
        }

        $text = implode("\n", $lines);
        $rows = $this->productButtons($c, $product);

        $image = $product->images->sortByDesc('is_main')->first();
        $file = $image ? $this->imageContents($image->path) : null;

        if ($file !== null && $c->photo($file, basename($image->path), $text, $rows)) {
            return;
        }

        $c->show($text, $rows);
    }

    public function add(BotContext $c, int $variantId): void
    {
        $this->cart->add($variantId, 1);
        $c->toast($c->t('product.added', ['count' => $this->cart->summary()['count']]));
    }

    public function toggleFavorite(BotContext $c, int $productId): void
    {
        $product = $this->visible($c, $productId);
        if (! $product) {
            return;
        }

        $added = $this->wishlist->toggle($product);
        $c->toast($c->t($added ? 'product.saved' : 'product.unsaved'));
        $c->updateButtons($this->productButtons($c, $product));
    }

    public function review(BotContext $c, int $productId): void
    {
        $product = $this->visible($c, $productId);
        if (! $product) {
            return;
        }

        if ($this->comments->hasRated($c->user, $product)) {
            $c->toast($c->t('review.already'), true);

            return;
        }

        $stars = array_map(fn (int $n) => $c->button($n.' ⭐', "rvs:{$product->id}:{$n}"), range(1, 5));

        $c->send($c->t('review.rate', ['name' => e($product->name)]), ['inline_keyboard' => [$stars]]);
    }

    public function reviewStars(BotContext $c, int $productId, int $rating): void
    {
        if ($rating < 1 || $rating > 5 || ! $this->visible($c, $productId)) {
            return;
        }

        $c->setState(['flow' => 'review', 'product' => $productId, 'rating' => $rating]);
        $c->show($c->t('review.text', ['rating' => $rating]), [[$c->button($c->t('skip'), 'rvskip')]]);
    }

    /** @param  array<string, mixed>  $state */
    public function reviewText(BotContext $c, array $state, string $text): void
    {
        $product = $this->visible($c, (int) ($state['product'] ?? 0));
        $c->clearState();
        if (! $product) {
            return;
        }

        try {
            $this->comments->add($c->user, $product, Str::limit($text, CommentService::MAX_LENGTH, ''), (int) $state['rating']);
            $c->send($c->t('review.thanks'), $c->mainKeyboard());
        } catch (DomainException) {
            $c->send($c->t('review.already'), $c->mainKeyboard());
        }
    }

    public function reviewSkip(BotContext $c): void
    {
        $state = $c->state();
        if (($state['flow'] ?? null) !== 'review') {
            $c->toast($c->t('outdated'));

            return;
        }

        $this->reviewText($c, $state, '');
    }

    public function myReviews(BotContext $c): void
    {
        $reviews = Comment::query()
            ->where('user_id', $c->user->id)
            ->where('commentable_type', (new Product)->getMorphClass())
            ->with('commentable')
            ->latest('id')
            ->limit(10)
            ->get();

        $lines = [$c->t('review.mine')];
        $rows = [];
        foreach ($reviews->values() as $index => $review) {
            $number = $index + 1;
            $stars = $review->rating ? str_repeat('⭐', $review->rating) : '💬';
            $lines[] = "\n{$number}. <b>".e($review->commentable?->name ?? '—')."</b> {$stars}"
                .($review->body !== '' ? "\n".e(Str::limit($review->body, 200)) : '');
            $rows[] = [$c->button($c->t('delete')." #{$number}", 'rvd:'.$review->id)];
        }

        if ($reviews->isEmpty()) {
            $lines[] = "\n".$c->t('review.none');
        }

        $rows[] = [$c->button($c->t('back'), 'prof')];

        $c->show(implode("\n", $lines), $rows);
    }

    public function deleteReview(BotContext $c, int $commentId): void
    {
        $review = Comment::query()->where('user_id', $c->user->id)->find($commentId);
        if ($review) {
            $this->comments->delete($review);
            $c->toast($c->t('deleted'));
        }

        $this->myReviews($c);
    }

    private function visible(BotContext $c, int $id): ?Product
    {
        $product = Product::query()->active()->with(['brand', 'images', 'activeVariants'])->find($id);

        if (! $product || $product->activeVariants->isEmpty()) {
            $c->toast($c->t('product.unavailable'), true);

            return null;
        }

        return $product;
    }

    /** @return array<int, array<int, array<string, mixed>>> */
    private function productButtons(BotContext $c, Product $product): array
    {
        $rows = $product->activeVariants
            ->sortBy(fn ($v) => (float) $v->final_price)
            ->map(fn ($v) => [(float) $v->stock >= 1
                ? $c->button('➕ '.$v->name.' — '.Money::display($v->final_price), 'add:'.$v->id)
                : $c->button("⛔ {$v->name} — ".$c->t('product.sold_out'), 'soldout')])
            ->values()
            ->all();

        $saved = WishlistItem::query()
            ->where('user_id', $c->user->id)->where('product_id', $product->id)->exists();

        $rows[] = [
            $c->button($c->t($saved ? 'product.unsave' : 'product.save'), 'fav:'.$product->id),
            $c->button($c->t('product.review'), 'rv:'.$product->id),
        ];
        $rows[] = [$c->button($c->t('menu.cart'), 'cart'), $c->button($c->t('menu.catalog'), 'cat')];
        if ($app = $c->appRow('products/'.$product->slug)) {
            $rows[] = $app;
        }

        return $rows;
    }

    /** Rasm faylining mazmuni (Telegram SVG ni qabul qilmaydi). */
    private function imageContents(string $path): ?string
    {
        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return null;
        }

        if (str_starts_with($path, 'foodmart/')) {
            $file = public_path($path);

            return is_file($file) ? (string) file_get_contents($file) : null;
        }

        $disk = Storage::disk('public');

        return $disk->exists($path) ? $disk->get($path) : null;
    }
}
