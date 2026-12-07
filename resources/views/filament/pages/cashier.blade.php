<x-filament-panels::page>
    @include('filament.partials.pos-styles')
    @include('filament.partials.pos-queue-styles')
    @include('partials.first-run', ['role' => 'cashier'])

    @php
        $stats = $this->stats;
        $money = fn ($value) => \App\Support\CourierText::money($value);
        $queueTotals = collect($this->queue);
        $todo = $queueTotals['new']['total'] + $queueTotals['courier']['total'] + $queueTotals['cash']['total'];
    @endphp

    <div
        class="pos"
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
        x-init="window.__posLive && window.__posLive(); window.__posLive = window.MagLive ? MagLive.private('orders.staff', { '*': () => { clearTimeout(window.__posT); window.__posT = setTimeout(() => $wire.refreshOrders(), 300); } }) : null"
        wire:poll.{{ \App\Support\Live::enabled() ? '60s' : '10s' }}="refreshOrders"
    >
        <div class="pos-topbar">
            <div class="pos-tabs">
                <button type="button" wire:click="setSection('queue')" class="pos-tab {{ $section === 'queue' ? 'on' : '' }}">
                    <i></i> {{ __('ux_cashier.tabs.queue') }} @if ($todo > 0)<em>{{ $todo }}</em>@endif
                </button>
                <button type="button" wire:click="setSection('all')" class="pos-tab {{ $section === 'all' ? 'on' : '' }}">
                    <i></i> {{ __('ux_cashier.tabs.all') }}
                </button>
                <button type="button" wire:click="setSection('money')" class="pos-tab {{ $section === 'money' ? 'on' : '' }}">
                    <i></i> {{ __('ux_cashier.tabs.money') }} @if ($stats['to_settle'] > 0)<em>{{ $stats['to_settle'] }}</em>@endif
                </button>
            </div>
            <div class="pos-tools">
                <button type="button" class="pos-btn pos-btn-ghost" x-show="! sound" x-on:click="enable()">🔔 {{ __('ux_cashier.sound_on') }}</button>
                <span x-show="sound" style="display: none" class="pos-chip pos-chip-green">🔔 {{ __('ux_cashier.sound_enabled') }}</span>
            </div>
        </div>

        @if ($section === 'queue')
            @include('filament.cashier.queue')
        @elseif ($section === 'all')
            <div class="pos-layout">
                <div class="pos-main">
                    <section class="pos-panel">
                        <div class="pos-panel-head">
                            <h2 class="pos-h2">{{ __('ux_cashier.tabs.all') }}</h2>
                            <input type="search" class="pos-search" placeholder="{{ __('ux_cashier.all.search') }}" wire:model.live.debounce.400ms="search">
                        </div>

                        <div class="pos-filters">
                            <select class="pos-search" wire:model.live="statusFilter">
                                <option value="">{{ __('Barcha holatlar') }}</option>
                                @foreach ($this->statusOptions() as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <select class="pos-search" wire:model.live="courierFilter">
                                <option value="">{{ __('Barcha kuryerlar') }}</option>
                                <option value="none">{{ __('Kuryer yo\'q') }}</option>
                                @foreach ($this->filterCouriers() as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                            <input type="date" class="pos-search" wire:model.live="dateFrom" title="{{ __('Sanadan') }}">
                            <input type="date" class="pos-search" wire:model.live="dateTo" title="{{ __('Sanagacha') }}">
                            @if ($this->hasFilters())
                                <button type="button" class="pos-btn pos-btn-ghost" wire:click="clearFilters">{{ __('Tozalash') }}</button>
                            @endif
                        </div>

                        <div class="pos-orders">
                            @forelse ($this->orders as $order)
                                @include('filament.cashier.card', ['order' => $order, 'fresh' => in_array($order->id, $freshIds, true)])
                            @empty
                                <div class="pos-empty">{{ __('ux_cashier.all.empty') }}</div>
                            @endforelse
                        </div>
                    </section>
                </div>

                <aside class="pos-panel pos-feed">
                    <div class="pos-panel-head">
                        <h2 class="pos-h2">{{ __('Buyurtmalar lentasi') }} <span class="pos-live"></span></h2>
                        <span class="pos-muted">{{ __('Oxirgi: :value', ['value' => $this->recent->count()]) }}</span>
                    </div>
                    @forelse ($this->recent as $order)
                        <a href="{{ $this->orderUrl($order) }}" class="pos-feed-row" wire:key="recent-{{ $order->id }}">
                            <span>
                                <b>{{ $order->number }}</b>
                                <x-filament::badge :color="$order->status->getColor()" size="sm">{{ $order->status->getLabel() }}</x-filament::badge>
                            </span>
                            <span>{{ $money($order->total_price) }}</span>
                        </a>
                    @empty
                        <div class="pos-empty">{{ __('Bugun buyurtma hali yo\'q') }}</div>
                    @endforelse
                </aside>
            </div>
        @else
            <div class="pos-stats">
                <div class="pos-stat" style="--tone: #34d399">
                    <span class="ico"><x-filament::icon icon="heroicon-o-banknotes" class="h-6 w-6" /></span>
                    <div><small>{{ __('Kassadagi naqd (bugun)') }}</small><b>{{ $money($stats['cash_today']) }}</b></div>
                </div>
                <div class="pos-stat" style="--tone: #6366f1">
                    <span class="ico"><x-filament::icon icon="heroicon-o-check-badge" class="h-6 w-6" /></span>
                    <div><small>{{ __('Tasdiq kutmoqda (:value)', ['value' => $stats['awaiting_count']]) }}</small><b>{{ $money($stats['awaiting_sum']) }}</b></div>
                </div>
                <div class="pos-stat" style="--tone: #2dd4bf">
                    <span class="ico"><x-filament::icon icon="heroicon-o-truck" class="h-6 w-6" /></span>
                    <div><small>{{ __('Kuryer haqi (bugun)') }}</small><b>{{ $money($stats['earned_today']) }}</b></div>
                </div>
                <div class="pos-stat" style="--tone: #fb7185">
                    <span class="ico"><x-filament::icon icon="heroicon-o-clock" class="h-6 w-6" /></span>
                    <div><small style="color: #fb7185">{{ __('Kuryerlar qarzi') }}</small><b style="color: #fb7185">{{ $money($stats['debt']) }}</b></div>
                </div>
                <div class="pos-stat pos-stat-status">
                    <div class="pos-status-row">
                        <span class="pos-muted">{{ __('Smenadagi kuryerlar') }}</span>
                        <span class="pos-chip {{ $stats['on_shift'] > 0 ? 'pos-chip-green' : 'pos-chip-amber' }}">
                            {{ $stats['on_shift'] }} / {{ $stats['couriers'] }}
                        </span>
                    </div>
                    <button type="button" class="pos-btn pos-btn-green pos-btn-wide" wire:click="setStand('settle')">
                        {{ __('Smena qabuli:value', ['value' => $stats['to_settle'] > 0 ? ' ('.$stats['to_settle'].')' : '']) }}
                    </button>
                </div>
            </div>

            <section class="pos-panel">
                <div class="pos-panel-head">
                    <div>
                        <h2 class="pos-h2">{{ __('ux_cashier.money.stand_title') }}</h2>
                        <p class="pos-muted">{{ __('ux_cashier.money.stand_hint') }}</p>
                    </div>
                </div>

                <div class="pos-tabs">
                    <button type="button" wire:click="setStand('shift')" class="pos-tab {{ $stand === 'shift' ? 'on' : '' }}">
                        <i></i> {{ __('Smenada') }} <em>{{ $stats['on_shift'] }}</em>
                    </button>
                    <button type="button" wire:click="setStand('debt')" class="pos-tab {{ $stand === 'debt' ? 'on' : '' }}">
                        <i></i> {{ __('Qarzdorlar') }}
                    </button>
                    <button type="button" wire:click="setStand('settle')" class="pos-tab {{ $stand === 'settle' ? 'on' : '' }}">
                        <i></i> {{ __('Smena qabuli') }} <em>{{ $stats['to_settle'] }}</em>
                    </button>
                </div>

                @forelse ($this->standRows as $row)
                    @php($courier = $row['courier'])
                    <div class="pos-courier" wire:key="stand-{{ $stand }}-{{ $courier->id }}-{{ $row['shift']?->id }}">
                        <span class="pos-avatar">{{ mb_strtoupper(mb_substr($courier->user?->name ?? '?', 0, 1)) }}</span>
                        <div class="pos-courier-info">
                            <b>{{ $courier->user?->name ?? '#'.$courier->id }}</b>
                            <span class="pos-muted">
                                @if ($courier->phone)<a href="{{ \App\Support\MapLink::tel($courier->phone) }}" class="pos-muted">{{ $courier->phone }}</a>@endif
                                @if ($row['shift']) {{ __('· yig\'ilgan :cash_collected', ['cash_collected' => $money($row['shift']->cash_collected)]) }} @endif
                            </span>
                        </div>
                        <div class="pos-courier-debt {{ (float) $row['debt'] > 0 ? 'pos-red' : 'pos-muted' }}">
                            <small>{{ __('Qarz') }}</small>
                            <b>{{ $money($row['debt']) }}</b>
                        </div>
                        <div class="pos-courier-actions">
                            @if ($row['shift'])
                                <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('settle', { shift: {{ $row['shift']->id }}, courier: {{ $courier->id }} })">{{ __('✓ Qabul qilish') }}</button>
                            @else
                                <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('handover', { courier: {{ $courier->id }} })">{{ __('+ Kassaga') }}</button>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="pos-empty">
                        @if ($stand === 'debt') {{ __('Qarzdor kuryer yo\'q.') }}
                        @elseif ($stand === 'settle') {{ __('Qabul kutayotgan smena yo\'q.') }}
                        @else {{ __('Hozir smenada kuryer yo\'q.') }}
                        @endif
                    </div>
                @endforelse
            </section>
        @endif
    </div>
</x-filament-panels::page>
