{{-- $posts: PostService::latest() (HomeController). Maqola bo'lmasa blok chiqmaydi. --}}
@if (count($posts) > 0)
<section class="mt-14">
    <x-section-heading :eyebrow="__('home.blog.eyebrow')" :title="__('home.blog.title')" :sub="__('home.blog.sub')" :href="route('blog.index')" :cta="__('home.blog.cta')" />
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        @foreach ($posts as $post)
            <x-blog-card :post="$post" />
        @endforeach
    </div>
</section>
@endif
