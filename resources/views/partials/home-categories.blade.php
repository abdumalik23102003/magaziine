{{-- $categories: HomeController dan (Category::rootsWithCounts) --}}
@if ($categories->isNotEmpty())
    <section class="mt-14">
        <x-section-heading :eyebrow="__('home.categories.eyebrow')" :title="__('home.categories.title')" :sub="__('home.categories.sub')" :href="route('catalog.index')" :cta="__('home.categories.cta')" />
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
            @foreach ($categories as $cat)
                <x-category-tile
                    :name="$cat->name"
                    :img="$cat->icon_url"
                    :count="$cat->items_count"
                    :href="route('catalog.category', $cat->slug)"
                />
            @endforeach
        </div>
    </section>
@endif
