<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    @php
        $order = $this->getRecord();
        $money = fn ($value) => \App\Support\CourierText::money($value);
        $tz = \App\Support\LocalDay::timezone();
        $at = fn ($value) => $value?->copy()->timezone($tz)->format('d.m.Y H:i') ?? '—';
        $canEdit = $this->canEditOrder();
        $courier = $order->courier()->with('user:id,name')->first();
        $qty = fn ($value) => rtrim(rtrim((string) $value, '0'), '.');
    @endphp

    <style>
        .o360 { display: flex; flex-direction: column; gap: 1rem; }
        .o360-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .o360-top h2 { margin: 0; font-size: 1.6rem; font-weight: 800; }
        .o360-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(19rem, 1fr)); gap: 1rem; }
        .o360-row { display: flex; justify-content: space-between; gap: 1rem; padding: .35rem 0; border-bottom: 1px dashed var(--pos-line); }
        .o360-row span:first-child { opacity: .62; }
        .o360-row span:last-child { text-align: right; word-break: break-word; }
        .o360-actions { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .85rem; }
        .o360-table { width: 100%; border-collapse: collapse; }
        .o360-table th { text-align: left; font-size: .7rem; letter-spacing: .08em; text-transform: uppercase; opacity: .6; padding: .4rem .5rem; }
        .o360-table td { padding: .55rem .5rem; border-top: 1px solid var(--pos-line); vertical-align: middle; }
        .o360-table .num { text-align: right; white-space: nowrap; }
        .o360-total td { font-weight: 700; }
        .o360-line { opacity: .62; text-decoration: line-through; }
        .o360-history { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .6rem; }
        .o360-history li { padding: .65rem .85rem; border-radius: .8rem; border: 1px solid var(--pos-line); border-left-width: 4px; }
        .o360-history li.k-status { border-left-color: var(--pos-blue); }
        .o360-history li.k-edit { border-left-color: var(--pos-amber); }
        .o360-history li.k-money { border-left-color: var(--pos-green); }
        .o360-history small { display: block; opacity: .62; }
        .o360-history ul { margin: .3rem 0 0; padding-left: 1.1rem; font-size: .85rem; }
    </style>

    <div class="pos o360">
        <div class="o360-top">
            <h2>{{ $order->number }}</h2>
            <span class="pos-order-badges">
                <x-filament::badge :color="$order->status->getColor()">{{ $order->status->getLabel() }}</x-filament::badge>
                @if ($order->payment_status)
                    <x-filament::badge color="gray">{{ $order->payment_status->label() }}</x-filament::badge>
                @endif
            </span>
            <span class="pos-muted">Yaratildi: {{ $at($order->created_at) }}</span>
            @if ($canEdit)
                <button type="button" class="pos-btn pos-btn-blue" wire:click="mountAction('status')">Holatni o'zgartirish</button>
            @endif
        </div>

        <div class="o360-grid">
            <section class="pos-panel">
                <h2 class="pos-h2">Mijoz</h2>
                <div class="o360-row"><span>Qabul qiluvchi</span><span>{{ $order->customer_name ?: '—' }}</span></div>
                <div class="o360-row"><span>Telefon</span><span>@if ($order->phone)<a href="{{ \App\Support\MapLink::tel($order->phone) }}">{{ $order->phone }}</a>@else — @endif</span></div>
                <div class="o360-row"><span>Hisob</span><span>{{ $order->user?->email ?? $order->user?->name ?? '—' }}</span></div>
                <div class="o360-row"><span>Yetkazish usuli</span><span>{{ $order->delivery_method ?: '—' }}</span></div>
                <div class="o360-row"><span>To'lov usuli</span><span>{{ $order->payment_method ?: '—' }}</span></div>
                <div class="o360-row"><span>Izoh</span><span>{{ $order->note ?: '—' }}</span></div>
                @if ($canEdit)
                    <div class="o360-actions"><button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('details')">Ma'lumotni tahrirlash</button></div>
                @endif
            </section>

            <section class="pos-panel">
                <h2 class="pos-h2">Manzil</h2>
                <div class="o360-row"><span>Manzil</span><span>@if ($addressMap = $order->map_url ?? \App\Support\MapLink::search($order->address))<a href="{{ $addressMap }}" target="_blank" rel="noopener">{{ $order->address ?: '—' }}</a>@else — @endif</span></div>
                <div class="o360-row"><span>Kvartira / kirish / qavat</span><span>{{ collect([$order->delivery_apartment, $order->delivery_entrance, $order->delivery_floor])->map(fn ($v) => $v ?: '—')->implode(' / ') }}</span></div>
                <div class="o360-row">
                    <span>Pin</span>
                    <span>
                        @if ($order->hasLocation())
                            <a href="{{ $order->map_url }}" target="_blank" rel="noopener">{{ $order->delivery_lat }}, {{ $order->delivery_lng }} · Yandex Xaritada ochish</a>
                        @else
                            yo'q
                        @endif
                    </span>
                </div>
                @if ($canEdit)
                    <div class="o360-actions"><button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('address')">Manzil va pin</button></div>
                @endif
            </section>

            <section class="pos-panel">
                <h2 class="pos-h2">Kuryer va pul</h2>
                <div class="o360-row"><span>Kuryer</span><span>{{ $courier?->user?->name ?? "biriktirilmagan" }}</span></div>
                <div class="o360-row"><span>Kuryer telefoni</span><span>@if ($courier?->phone)<a href="{{ \App\Support\MapLink::tel($courier->phone) }}">{{ $courier->phone }}</a>@else — @endif</span></div>
                <div class="o360-row"><span>Biriktirilgan</span><span>{{ $at($order->assigned_at) }}</span></div>
                <div class="o360-row"><span>ETA</span><span>{{ $at($order->eta_at) }}</span></div>
                <div class="o360-row"><span>Olinadigan summa</span><span>{{ $money($order->cash_due) }}</span></div>
                <div class="o360-row"><span>Kuryer olgan</span><span>{{ $order->collected_amount !== null ? $money($order->collected_amount) : '—' }}</span></div>
                <div class="o360-row"><span>Tasdiqlagan</span><span>{{ $order->confirmedBy?->name ?? '—' }} · {{ $at($order->confirmed_at) }}</span></div>
                <p class="pos-muted" style="margin: .6rem 0 0">Kuryer biriktirish, almashtirish va ETA sahifa tepasidagi tugmalarda.</p>
            </section>
        </div>

        <section class="pos-panel">
            <div class="pos-panel-head">
                <h2 class="pos-h2">Mahsulotlar</h2>
                @if ($canEdit)
                    <button type="button" class="pos-btn pos-btn-green" wire:click="mountAction('addItem')">+ Mahsulot qo'shish</button>
                @endif
            </div>
            <div style="overflow-x: auto">
                <table class="o360-table">
                    <thead>
                        <tr><th>ID</th><th>Mahsulot</th><th class="num">Narx</th><th class="num">Soni</th><th class="num">Summa</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($this->lines as $item)
                            <tr wire:key="line-{{ $item->id }}" class="{{ $item->is_unavailable ? 'o360-line' : '' }}">
                                <td><span class="pos-id">P{{ $item->variant?->product_id ?? '?' }}·V{{ $item->product_variant_id ?? '?' }}</span></td>
                                <td>
                                    {{ $item->product_name }} / {{ $item->variant_name }}
                                    @if ($item->is_unavailable) <x-filament::badge color="danger" size="sm">Yo'q{{ $item->unavailable_reason ? ': '.$item->unavailable_reason : '' }}</x-filament::badge> @endif
                                </td>
                                <td class="num">{{ $money($item->price) }}</td>
                                <td class="num">× {{ $qty($item->quantity) }}</td>
                                <td class="num">{{ $money((float) $item->price * (float) $item->quantity) }}</td>
                                <td class="num">
                                    @if ($canEdit)
                                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('qty', { item: {{ $item->id }} })">✎</button>
                                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="mountAction('removeItem', { item: {{ $item->id }} })">✕</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="o360-total"><td colspan="4" class="num">Mahsulotlar</td><td class="num">{{ $money($order->subtotal) }}</td><td></td></tr>
                        <tr class="o360-total"><td colspan="4" class="num">Soliq</td><td class="num">{{ $money($order->tax) }}</td><td></td></tr>
                        <tr class="o360-total"><td colspan="4" class="num">Yetkazish haqi</td><td class="num">{{ $money($order->delivery_fee) }}</td><td></td></tr>
                        <tr class="o360-total"><td colspan="4" class="num">Jami</td><td class="num">{{ $money($order->total_price) }}</td><td></td></tr>
                    </tfoot>
                </table>
            </div>
            @if (! $canEdit)
                <p class="pos-muted" style="margin: .75rem 0 0">Yakunlangan yoki bekor qilingan buyurtma tahrirlanmaydi.</p>
            @endif
        </section>

        <section class="pos-panel">
            <h2 class="pos-h2" style="margin-bottom: .85rem">Tarix</h2>
            <ul class="o360-history">
                @forelse ($this->history->reverse() as $entry)
                    <li class="k-{{ $entry['kind'] }}">
                        <b>{{ $entry['title'] }}</b>
                        <small>{{ $at($entry['at']) }}@if ($entry['actor']) · {{ $entry['actor'] }}@endif</small>
                        @if ($entry['lines'] !== [])
                            <ul>@foreach ($entry['lines'] as $line)<li style="border: 0; padding: 0">{{ $line }}</li>@endforeach</ul>
                        @endif
                        @if ($entry['reason']) <small>Sabab: {{ $entry['reason'] }}</small> @endif
                    </li>
                @empty
                    <li class="pos-muted">Tarix hali yo'q.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-filament-panels::page>
