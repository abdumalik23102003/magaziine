<x-filament-widgets::widget>
    <x-filament::section heading="Eng ko'p sotilgan 5 tovar">
        @forelse ($products as $i => $product)
            <div style="display:flex;justify-content:space-between;gap:1rem;padding:.4rem 0;border-bottom:1px solid rgba(127,127,127,.15)">
                <span>{{ $i + 1 }}. {{ $product['name'] }}</span>
                <span style="opacity:.7;white-space:nowrap">{{ rtrim(rtrim(number_format($product['quantity'], 3, '.', ' '), '0'), '.') }} dona · {{ $product['revenue_label'] }}</span>
            </div>
        @empty
            <p style="opacity:.6">Bu davrda sotuv yo'q.</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
