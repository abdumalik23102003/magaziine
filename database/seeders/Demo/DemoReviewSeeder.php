<?php

namespace Database\Seeders\Demo;

use App\Enums\ApprovalStatus;
use App\Enums\PostStatus;
use App\Enums\UserRole;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\CommentService;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/** Mahsulotga 0-8 izoh va reyting (4-5 yulduz ko'proq), ba'zilariga javob. Agregatlarni CommentService qayta hisoblaydi. */
class DemoReviewSeeder extends Seeder
{
    private const STARS = [5, 5, 5, 5, 5, 5, 4, 4, 4, 4, 4, 3, 3, 2, 1];

    public function run(): void
    {
        $texts = require __DIR__.'/data/texts.php';
        $locale = Settings::locale();
        $reviews = $texts['reviews'][$locale];
        $replies = $texts['replies'][$locale];
        $comments = app(CommentService::class);
        $customers = User::query()->where('role', UserRole::Customer->value)->where('email', 'like', 'customer%')->orderBy('id')->get();
        $staff = User::query()->where('email', 'like', 'admin@%')->first();

        $products = Product::query()->where('is_active', true)->where('approval_status', ApprovalStatus::Approved->value)->orderBy('id')->get();

        foreach ($products as $product) {
            $count = mt_rand(0, min(8, $customers->count()));

            foreach ($customers->map(fn (User $c): array => [mt_rand(), $c])->sortBy(0)->pluck(1)->take($count) as $customer) {
                $rating = self::STARS[mt_rand(0, count(self::STARS) - 1)];
                $comment = $comments->add($customer, $product, $reviews[mt_rand(0, count($reviews) - 1)], $rating);

                if (mt_rand(1, 100) <= 15) {
                    $comments->add($staff, $product, $replies[mt_rand(0, count($replies) - 1)], null, $comment->id);
                }
            }
        }

        foreach (Post::query()->where('status', PostStatus::Published->value)->get() as $post) {
            foreach ($customers->take(3) as $customer) {
                $comments->add($customer, $post, $reviews[mt_rand(0, count($reviews) - 1)]);
            }
        }
    }
}
