<x-filament-panels::page>
    <div
        x-data
        x-init="window.__boardLive && window.__boardLive(); window.__boardLive = window.MagLive ? MagLive.private('orders.staff', { '*': () => { clearTimeout(window.__boardT); window.__boardT = setTimeout(() => $wire.refreshBoard(), 300); } }) : null"
        wire:poll.{{ \App\Support\Live::enabled() ? '60s' : '10s' }}="refreshBoard"
        style="display:flex;flex-direction:column;gap:1.5rem"
    >
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.75rem;align-items:start">
            @foreach ($this->columns as $key => $column)
                <section style="background:rgba(127,127,127,.08);border-radius:.75rem;padding:.6rem;min-height:8rem" data-column="{{ $key }}">
                    <h3 style="font-weight:600;margin-bottom:.5rem;display:flex;justify-content:space-between">
                        <span>{{ $column['label'] }}</span><span style="opacity:.6">{{ $column['total'] }}</span>
                    </h3>
                    @forelse ($column['cards'] as $card)
                        <a href="{{ $card['url'] }}" style="display:block;background:rgba(127,127,127,.12);border-radius:.5rem;padding:.5rem;margin-bottom:.4rem;border-left:4px solid {{ $card['late'] ? '#ef4444' : 'transparent' }}">
                            <div style="font-weight:600">{{ $card['number'] }} @if ($card['late'])<span style="color:#ef4444;font-size:.75rem">{{ __('kechikkan') }}</span>@endif</div>
                            <div style="font-size:.8rem;opacity:.75">{{ $card['customer'] }}</div>
                            <div style="font-size:.75rem;opacity:.6">
                                {{ $card['courier'] ? '🛵 '.$card['courier'] : __('Kuryer yo\'q') }} · {{ $card['age'] }}
                            </div>
                        </a>
                    @empty
                        <p style="opacity:.5;font-size:.8rem">{{ __('Bo\'sh') }}</p>
                    @endforelse
                </section>
            @endforeach
        </div>

        <x-filament::section :heading="__('Smenadagi kuryerlar')">
            @forelse ($this->couriers as $courier)
                <div style="display:flex;justify-content:space-between;gap:1rem;padding:.4rem 0;border-bottom:1px solid rgba(127,127,127,.15)" data-courier="{{ $courier['id'] }}">
                    <span>{{ $courier['name'] }} @if ($courier['on_pause'])<em style="opacity:.6">{{ __('(pauzada)') }}</em>@endif</span>
                    <span style="opacity:.75">
                        @if ($courier['order_url'])<a href="{{ $courier['order_url'] }}">{{ $courier['order_number'] }}</a>@else {{ __('bo\'sh') }} @endif
                        @if ($courier['map_url']) · <a href="{{ $courier['map_url'] }}" target="_blank" rel="noopener">{{ __('xarita, :value', ['value' => $courier['location_age']]) }}</a>@else {{ __('· joy noma\'lum') }} @endif
                    </span>
                </div>
            @empty
                <p style="opacity:.6">{{ __('Hozir smenada kuryer yo\'q.') }}</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-panels::page>
