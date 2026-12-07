<?php

namespace Database\Seeders\Demo;

use App\Enums\PostStatus;
use App\Models\Brand;
use App\Models\Post;
use App\Models\User;
use App\Support\Demo\DemoImageFactory;
use App\Support\MediaPaths;
use Database\Seeders\Demo\Concerns\PicksLocale;
use Illuminate\Database\Seeder;

/** To'rtta maqola: nashr qilingan, moderatsiyada, rad etilgan holatlar. */
class DemoPostSeeder extends Seeder
{
    use PicksLocale;

    public function run(): void
    {
        $domain = (require __DIR__.'/data/people.php')['domain'];
        $authors = [
            'admin' => User::query()->where('email', "admin@{$domain}")->first(),
            'partner' => User::query()->where('email', "partner@{$domain}")->first(),
        ];
        $brands = Brand::query()->pluck('id', 'name');

        foreach ((require __DIR__.'/data/texts.php')['posts'] as [$slug, $tag, $titles, $excerpts, $status, $daysAgo, $brand, $author]) {
            $excerpt = $this->pick($excerpts);
            $post = new Post([
                'brand_id' => $brand ? $brands[$brand] : null,
                'title' => $this->pick($titles),
                'slug' => $slug,
                'tag' => $tag,
                'excerpt' => $excerpt,
                'body' => $excerpt."\n\n".$this->pick(["Mavsumiy mahsulotlarni tanlang, sovuqda saqlang va tez iste'mol qiling.", 'Выбирайте сезонные продукты, храните в холоде и ешьте быстрее.', 'Buy seasonal, store cold and eat soon.']),
                'cover_path' => DemoImageFactory::store(MediaPaths::POST_COVERS.'/'.$slug.'.jpg', $this->english($titles), 800, 450, 'posts/'.$slug),
            ]);

            $post->forceFill([
                'user_id' => $authors[$author]?->id,
                'status' => PostStatus::from($status),
                'published_at' => $status === 'published' ? now()->subDays($daysAgo) : null,
                'rejection_reason' => $status === 'rejected' ? $this->pick(['Iltimos, degustatsiya izohlari va rasm qo\'shing.', 'Добавьте описание вкуса и фото.', 'Please add the tasting notes and a photo.']) : null,
            ])->save();
        }
    }
}
