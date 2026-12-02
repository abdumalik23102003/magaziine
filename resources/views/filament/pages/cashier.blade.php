<x-filament-panels::page>
    <style>
        .cs-bar { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: .75rem; }
        .cs-grid { display: grid; grid-template-columns: minmax(0, 1fr) 18rem; gap: 1rem; align-items: start; }
        .cs-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(19rem, 1fr)); gap: .75rem; align-content: start; }
        .cs-side { display: flex; flex-direction: column; gap: .25rem; padding: .75rem; }
        .cs-side a { display: flex; justify-content: space-between; gap: .5rem; padding: .35rem 0; border-bottom: 1px solid rgba(128, 128, 128, .2); font-size: .85rem; }
        .cs-empty { padding: 2rem; text-align: center; opacity: .6; }
        @media (max-width: 1024px) { .cs-grid { grid-template-columns: minmax(0, 1fr); } }
    </style>

    <div
        x-data="{
            sound: false,
            audio: null,
            enable() {
                this.audio = new (window.AudioContext || window.webkitAudioContext)();
                this.sound = true;
                this.beep();
            },
            beep() {
                if (! this.sound || ! this.audio) return;
                const tone = this.audio.createOscillator();
                const volume = this.audio.createGain();
                tone.frequency.value = 880;
                volume.gain.value = 0.15;
                tone.connect(volume);
                volume.connect(this.audio.destination);
                tone.start();
                tone.stop(this.audio.currentTime + 0.35);
            },
        }"
        x-on:cashier-new-orders.window="beep()"
        wire:poll.10s="refreshOrders"
    >
        <div class="cs-bar">
            <x-filament::badge color="warning">Yangi: {{ $this->counts['pending'] }}</x-filament::badge>
            <x-filament::badge color="danger">Tasdiq kutmoqda: {{ $this->counts['waiting'] }}</x-filament::badge>
            <x-filament::badge color="gray">Faol: {{ $this->counts['active'] }}</x-filament::badge>
            <x-filament::button size="sm" color="gray" icon="heroicon-o-bell" x-show="! sound" x-on:click="enable()">
                Tovushni yoqish
            </x-filament::button>
            <span x-show="sound" style="display: none">🔔 Tovush yoqilgan</span>
        </div>

        @includeIf('filament.cashier.filters')

        <div class="cs-grid">
            <div class="cs-list">
                @forelse ($this->orders as $order)
                    @include('filament.cashier.card', ['order' => $order, 'fresh' => in_array($order->id, $freshIds, true)])
                @empty
                    <div class="fi-section cs-empty">Buyurtma yo'q.</div>
                @endforelse
            </div>

            <aside class="fi-section cs-side">
                <strong>Oxirgi buyurtmalar</strong>
                @foreach ($this->recent as $order)
                    <a href="{{ $this->orderUrl($order) }}" wire:key="recent-{{ $order->id }}">
                        <span>{{ $order->number }} · {{ $order->status->getLabel() }}</span>
                        <span>{{ \App\Support\CourierText::money($order->total_price) }}</span>
                    </a>
                @endforeach
            </aside>
        </div>
    </div>
</x-filament-panels::page>
