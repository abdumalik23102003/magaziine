<!-- Trust Features Strip -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-6">
<div class="dark-glass-card rounded-2xl p-4 sm:p-5 flex items-center gap-4">
<div class="w-12 h-12 rounded-xl bg-primary/10 border border-primary/30 flex items-center justify-center text-primary text-xl flex-shrink-0">
<i class="bi bi-truck"></i>
</div>
<div>
<h4 class="font-display font-bold text-sm text-text-crisp">{{ __('home.trust.delivery') }}</h4>
<p class="text-xs text-text-muted mt-0.5">{{ __('home.trust.delivery_text', ['amount' => \App\Support\Money::display(config('shop.free_delivery_from'))]) }}</p>
</div>
</div>
<div class="dark-glass-card rounded-2xl p-4 sm:p-5 flex items-center gap-4">
<div class="w-12 h-12 rounded-xl bg-primary/10 border border-primary/30 flex items-center justify-center text-primary text-xl flex-shrink-0">
<i class="bi bi-shield-check"></i>
</div>
<div>
<h4 class="font-display font-bold text-sm text-text-crisp">{{ __('home.trust.organic') }}</h4>
<p class="text-xs text-text-muted mt-0.5">{{ __('home.trust.organic_text') }}</p>
</div>
</div>
<div class="dark-glass-card rounded-2xl p-4 sm:p-5 flex items-center gap-4">
<div class="w-12 h-12 rounded-xl bg-primary/10 border border-primary/30 flex items-center justify-center text-primary text-xl flex-shrink-0">
<i class="bi bi-arrow-repeat"></i>
</div>
<div>
<h4 class="font-display font-bold text-sm text-text-crisp">{{ __('home.trust.refund') }}</h4>
<p class="text-xs text-text-muted mt-0.5">{{ __('home.trust.refund_text') }}</p>
</div>
</div>
<div class="dark-glass-card rounded-2xl p-4 sm:p-5 flex items-center gap-4">
<div class="w-12 h-12 rounded-xl bg-primary/10 border border-primary/30 flex items-center justify-center text-primary text-xl flex-shrink-0">
<i class="bi bi-headset"></i>
</div>
<div>
<h4 class="font-display font-bold text-sm text-text-crisp">{{ __('home.trust.help') }}</h4>
<p class="text-xs text-text-muted mt-0.5">{{ __('home.trust.help_text') }}</p>
</div>
</div>
</div>
