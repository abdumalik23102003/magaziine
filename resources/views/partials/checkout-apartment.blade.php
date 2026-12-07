{{-- Checkout: eng yaqin punkt, masofa va vaqt; lokatsiya yo'q bo'lsa qo'lda tanlash (TZ TG.5, TG.7). --}}
@php
    $selection = app(\App\Services\Apartments\ApartmentSelection::class);
    $apartments = $selection->options();
    $chosen = $selection->chosen();
@endphp
@if ($apartments->isNotEmpty())
    <section id="apartment-block" class="dark-glass-card rounded-3xl p-6"
             data-url="{{ route('checkout.apartment') }}" data-token="{{ csrf_token() }}">
        <h2 class="font-display font-bold text-xl text-text-crisp mb-1">{{ __('geo.checkout.title') }}</h2>
        <p id="apartment-line" class="mb-4 text-sm text-text-muted leading-relaxed" aria-live="polite">{{ __('geo.checkout.hint_pin') }}</p>

        <label for="apartment_id" class="block text-[10px] font-mono font-bold uppercase tracking-widest text-primary mb-2">{{ __('geo.checkout.choose') }}</label>
        <select id="apartment_id" name="apartment_id"
                class="w-full bg-surface-carbon border border-border-glass hover:border-primary/40 focus:border-primary rounded-xl py-2.5 px-4 text-sm text-text-crisp focus:outline-none focus:ring-2 focus:ring-primary/20 transition-all">
            <option value="">{{ __('geo.auto') }}</option>
            @foreach ($apartments as $point)
                <option value="{{ $point->id }}" @selected((string) old('apartment_id', is_int($chosen) ? $chosen : '') === (string) $point->id)>{{ $point->name }}</option>
            @endforeach
        </select>
        @error('apartment_id')
            <p class="mt-1 text-xs text-red-400">{{ $message }}</p>
        @enderror
    </section>
    <script src="{{ asset('js/pages/checkout-apartment.js') }}" defer></script>
@endif
