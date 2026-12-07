<x-filament-widgets::widget>
    <x-filament::section :heading="__('Kuryerlar samaradorligi')">
        @forelse ($couriers as $courier)
            <div style="display:flex;justify-content:space-between;gap:1rem;padding:.4rem 0;border-bottom:1px solid rgba(127,127,127,.15)">
                <span>{{ $courier['courier'] }}</span>
                <span style="opacity:.7;white-space:nowrap">{{ __(':value ta · :value2', ['value' => $courier['delivered'], 'value2' => $courier['average_minutes'] !== null ? $courier['average_minutes'].' daq. o\'rtacha' : '—']) }}</span>
            </div>
        @empty
            <p style="opacity:.6">{{ __('Bu davrda yetkazish yo\'q.') }}</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
