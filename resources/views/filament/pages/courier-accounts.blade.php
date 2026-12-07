<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    @php($money = fn ($value) => \App\Support\CourierText::money($value))
    @php($tz = \App\Support\LocalDay::timezone())

    <div class="pos">
        <section class="pos-panel">
            <div class="pos-panel-head">
                <h2 class="pos-h2">{{ __('Kuryerlar hisobi') }}</h2>
                <input type="search" class="pos-search" placeholder="{{ __('Ism yoki telefon') }}" wire:model.live.debounce.400ms="search">
            </div>

            @php($holdings = app(\App\Services\Couriers\CourierCustody::class)->holdings($this->rows->pluck('courier')))
            @forelse ($this->rows as $row)
                @php($courier = $row['courier'])
                <div class="pos-courier" wire:key="acc-{{ $courier->id }}">
                    <span class="pos-avatar">{{ mb_strtoupper(mb_substr($courier->user?->name ?? '?', 0, 1)) }}</span>
                    <div class="pos-courier-info">
                        <b>{{ $courier->user?->name ?? '#'.$courier->id }}</b>
                        <span class="pos-muted">
                            @if ($courier->phone)<a href="{{ \App\Support\MapLink::tel($courier->phone) }}" class="pos-muted">{{ $courier->phone }}</a>@endif
                            @if ($courier->on_shift) · <span class="pos-green">{{ __('smenada') }}</span> @endif
                            @if ($courier->status->value === 'blocked') · <span class="pos-red">{{ __('bloklangan') }}</span> @endif
                        </span>
                    </div>
                    <div class="pos-courier-debt {{ (float) $row['debt'] > 0 ? 'pos-red' : 'pos-muted' }}">
                        <small>{{ __('custody.to_hand_over') }}</small><b>{{ $money($row['debt']) }}</b>
                    </div>
                    <div class="pos-courier-debt">
                        <small>{{ __('custody.in_hand') }}</small><b>{{ $money($holdings[$courier->id]['custody'] ?? 0) }}</b>
                    </div>
                    <div class="pos-courier-debt">
                        <small>{{ __('custody.earned') }}</small><b>{{ $money($row['balance']) }}</b>
                    </div>
                    <div class="pos-courier-debt">
                        <small>{{ __('custody.pending') }}</small><b>{{ $money($holdings[$courier->id]['pending'] ?? 0) }}</b>
                    </div>
                    <div class="pos-courier-debt">
                        <small>{{ __('Bugun') }}</small><b>{{ $money($row['today']) }}</b>
                    </div>
                    <div class="pos-courier-actions" style="display: flex; flex-wrap: wrap; gap: .35rem; justify-content: flex-end">
                        <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('handover', { courier: {{ $courier->id }} })">{{ __('+ Kassaga') }}</button>
                        @if ($this->isAdmin())
                            <button type="button" class="pos-btn pos-btn-blue" wire:click="mountAction('bonus', { courier: {{ $courier->id }} })">{{ __('Bonus') }}</button>
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('penalty', { courier: {{ $courier->id }} })">{{ __('Jarima') }}</button>
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('payout', { courier: {{ $courier->id }} })">{{ __('To\'lov') }}</button>
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('adjustment', { courier: {{ $courier->id }} })">{{ __('Tuzatish') }}</button>
                        @endif
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="toggleHistory({{ $courier->id }})">{{ $openId === $courier->id ? __('Yopish') : __('Tarix') }}</button>
                    </div>
                </div>

                @if ($openId === $courier->id)
                    <div class="pos-panel" style="margin: .25rem 0 .75rem" wire:key="hist-{{ $courier->id }}">
                        @forelse ($this->history as $tx)
                            <div class="pos-feed-row">
                                <span>
                                    <b>{{ $tx->type->label() }}</b>
                                    <span class="pos-muted">{{ $tx->created_at->copy()->timezone($tz)->format('d.m H:i') }}{{ $tx->note ? ' · '.$tx->note : '' }}</span>
                                </span>
                                <b class="{{ (float) $tx->amount >= 0 ? 'pos-green' : 'pos-red' }}">{{ (float) $tx->amount >= 0 ? '+' : '−' }}{{ $money(abs((float) $tx->amount)) }}</b>
                            </div>
                        @empty
                            <div class="pos-empty">{{ __('Yozuv yo\'q.') }}</div>
                        @endforelse
                    </div>
                @endif
            @empty
                <div class="pos-empty">{{ __('Kuryer topilmadi.') }}</div>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
