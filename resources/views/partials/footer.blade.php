<footer class="border-t border-border-glass bg-surface-obsidian/95 mt-24">
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-12 pb-12 border-b border-border-glass">
<div class="lg:col-span-5">
<a class="flex items-center gap-3 mb-4 group" href="/">
<div class="w-9 h-9 rounded-xl bg-primary flex items-center justify-center text-surface-obsidian font-black text-lg shadow-[0_0_16px_rgba(0,245,155,0.4)] group-hover:scale-105 transition-transform">
<i class="bi bi-basket2-fill"></i>
</div>
<span class="font-display font-bold text-2xl text-text-crisp">
              FOOD<span class="text-primary italic">MART</span>
</span>
</a>
<p class="text-sm text-text-muted leading-relaxed max-w-sm mb-6">
            {{ __('site.footer.about') }}
          </p>
<div class="flex items-center gap-3 text-sm text-text-muted">
<span class="w-2.5 h-2.5 rounded-full bg-primary animate-pulse"></span>
<span class="font-mono text-xs text-text-crisp">{{ __('site.footer.logistics') }}</span>
</div>
</div>
<div class="lg:col-span-2">
<h5 class="font-display font-bold text-sm uppercase tracking-wider text-text-crisp mb-4">{{ __('site.footer.shop') }}</h5>
<ul class="space-y-2.5 text-sm text-text-muted font-medium">
@foreach ($navCategories as $navCategory)
<li><a class="hover:text-primary transition-colors" href="{{ route('catalog.category', $navCategory->slug) }}">{{ $navCategory->name }}</a></li>
@endforeach
<li><a class="hover:text-primary transition-colors" href="{{ route('catalog.index', ['discounted' => 1]) }}">{{ __('site.nav.deals') }}</a></li>
</ul>
</div>
<div class="lg:col-span-2">
<h5 class="font-display font-bold text-sm uppercase tracking-wider text-text-crisp mb-4">{{ __('site.footer.support') }}</h5>
<ul class="space-y-2.5 text-sm text-text-muted font-medium">
<li><a class="hover:text-primary transition-colors" href="{{ route('blog.index') }}">{{ __('site.footer.journal') }}</a></li>
<li><a class="hover:text-primary transition-colors" href="{{ route('profile') }}">{{ __('site.footer.track_order') }}</a></li>
<li><a class="hover:text-primary transition-colors" href="{{ route('pages.show', 'refund-policy') }}">{{ __('site.footer.refund_policy') }}</a></li>
<li><a class="hover:text-primary transition-colors" href="{{ route('pages.show', 'delivery-area') }}">{{ __('site.footer.delivery_area') }}</a></li>
<li><a class="hover:text-primary transition-colors" href="tel:+998901886641">{{ __('site.footer.contact') }}</a></li>
</ul>
</div>
<div class="lg:col-span-3">
<h5 class="font-display font-bold text-sm uppercase tracking-wider text-text-crisp mb-4">{{ __('site.footer.need_help') }}</h5>
<p class="text-xs text-text-muted mb-4 leading-relaxed">{{ __('site.footer.help_text') }}</p>
<a class="block text-sm font-display font-semibold text-text-crisp hover:text-primary transition-colors mb-3" href="tel:+998901886641">+998-90-188-6641</a>
<button type="button" onclick="window.dispatchEvent(new CustomEvent('support-chat:toggle', { detail: { handled: false } }))" class="water-ripple-target px-6 py-2.5 rounded-xl bg-primary hover:bg-emerald-400 text-surface-obsidian font-display font-bold text-xs uppercase tracking-wider transition-colors cursor-pointer">{{ __('site.footer.open_chat') }}</button>
</div>
</div>
<div class="pt-8 flex flex-col sm:flex-row justify-between items-center gap-4 text-xs font-mono text-zinc-500">
<div>{{ __('site.footer.rights', ['year' => date('Y')]) }}</div>
<div class="flex items-center gap-6">
<a class="hover:text-primary transition-colors" href="{{ route('pages.show', 'privacy-policy') }}">{{ __('site.footer.privacy') }}</a>
<a class="hover:text-primary transition-colors" href="{{ route('pages.show', 'terms-of-service') }}">{{ __('site.footer.terms') }}</a>
<a class="hover:text-primary transition-colors" href="{{ route('pages.show', 'security') }}">{{ __('site.footer.security') }}</a>
</div>
</div>
</div>
</footer>
