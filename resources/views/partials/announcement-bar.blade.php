<!-- Announcement Banner -->
<div class="border-b border-border-glass bg-surface-obsidian/90 backdrop-blur text-xs py-2 px-4 text-text-muted">
<div class="max-w-7xl mx-auto flex flex-wrap justify-between items-center gap-2">
<div class="flex flex-wrap items-center gap-x-2 gap-y-1">
<span class="hidden sm:inline-flex items-center justify-center w-2 h-2 rounded-full bg-primary animate-pulse"></span>
<span class="text-text-crisp font-medium">{{ __('site.announce.free_delivery', ['amount' => \App\Support\Money::display($cartData['free_from'])]) }}</span>
<span class="hidden sm:inline text-zinc-600">|</span>
<span class="text-zinc-400">{{ __('site.announce.promo') }}</span>
<span class="font-mono text-primary font-bold px-2 py-0.5 rounded bg-primary/10 border border-primary/20 tracking-wider">FRESHORGANIC</span>
</div>
<x-locale-switcher />
<div class="hidden md:flex items-center gap-3 text-zinc-400">
<button type="button" id="location-btn" data-url="{{ route('location.resolve', [], false) }}" data-approximate-url="{{ route('location.approximate', [], false) }}" title="{{ __('site.announce.update_location') }}" aria-label="{{ __('site.announce.update_location') }}" class="water-ripple-target group flex items-center gap-1.5 rounded-full px-3 py-1 hover:bg-white/5 hover:text-text-crisp transition-colors cursor-pointer">
<i class="bi bi-geo-alt-fill text-primary"></i>
<span>{{ __('site.announce.hub') }}</span>
<strong id="location-label" class="text-text-crisp max-w-[11rem] truncate">{{ session('location') ?? __(config('location.default')) }}</strong>
<i id="location-refresh" class="bi bi-arrow-repeat text-zinc-500 group-hover:text-primary"></i>
</button>
<button type="button" id="hotline-btn" title="{{ __('site.announce.open_chat') }}" aria-label="{{ __('site.announce.open_chat') }}" class="water-ripple-target flex items-center gap-1.5 rounded-full px-3 py-1 hover:bg-white/5 hover:text-text-crisp transition-colors cursor-pointer">
<i class="bi bi-headset text-primary"></i> {{ __('site.announce.hotline') }}
</button>
</div>
</div>
</div>
