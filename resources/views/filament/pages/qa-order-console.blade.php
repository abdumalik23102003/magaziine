<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    @php($order = $this->order)

    <div class="pos">
        <section class="pos-panel">
            <div class="pos-panel-head">
                <div>
                    <h2 class="pos-h2">{{ __('Buyurtma tanlang') }}</h2>
                    <p class="pos-muted">{{ __('Har tugma haqiqiy servisni chaqiradi: jurnal, kassa kitobi va Telegram xabarlari (QA jurnalida) ishlaydi.') }}</p>
                </div>
                <input type="search" class="pos-search" placeholder="{{ __('Raqam yoki mijoz ismi') }}" wire:model.live.debounce.400ms="search">
            </div>

            @forelse ($this->orders as $row)
                <div class="pos-courier" wire:key="qo-{{ $row->id }}">
                    <div class="pos-courier-info">
                        <b>{{ $row->number }}</b> · {{ $row->customer_name }}
                        <span class="pos-muted">
                            {{ $row->status->label() }}
                            @if ($row->courier) · {{ $row->courier->user?->name }} @endif
                        </span>
                    </div>
                    <button type="button" class="pos-btn {{ $orderId === $row->id ? 'pos-btn-blue' : 'pos-btn-ghost' }}" wire:click="selectOrder({{ $row->id }})">
                        {{ $orderId === $row->id ? __('Tanlangan') : __('Tanlash') }}
                    </button>
                </div>
            @empty
                <p class="pos-muted">{{ __('Buyurtma topilmadi.') }}</p>
            @endforelse
        </section>

        @if ($order)
            <section class="pos-panel" wire:key="qo-detail-{{ $order->id }}">
                <div class="pos-panel-head">
                    <div>
                        <h2 class="pos-h2">{{ $order->number }} · {{ $order->customer_name }}</h2>
                        <p class="pos-muted">
                            {{ __('Holat:') }} <b>{{ $order->status->label() }}</b>
                            {{ __('· Jami: :total_price · Olinadigan: :cash_due', ['total_price' => $order->total_price, 'cash_due' => $order->cash_due]) }}
                            @if ($order->collected_amount !== null) {{ __('· Olingan: :collected_amount', ['collected_amount' => $order->collected_amount]) }} @endif
                            {{ __('· To\'lov: :value', ['value' => $order->payment_status?->value ?? '-']) }}
                            @if ($order->getAttribute('delivery_code')) {{ __('· Kod: :value', ['value' => $order->getAttribute('delivery_code')]) }} @endif
                        </p>
                        <p class="pos-muted">{{ __('Kuryer: :value', ['value' => $order->courier?->user?->name ?? 'biriktirilmagan']) }}</p>
                    </div>
                </div>

                {{-- Xodim: ruxsat etilgan keyingi holatlar --}}
                <h3 class="pos-h2" style="font-size:1rem">{{ __('Xodim nomidan') }}</h3>
                <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:1rem">
                    @forelse ($this->staffTargets as $to)
                        <button type="button" class="pos-btn {{ $to->value === 'cancelled' ? 'pos-btn-ghost' : 'pos-btn-blue' }}"
                            wire:click="moveTo('{{ $to->value }}')"
                            @if ($to->value === 'cancelled') wire:confirm="Buyurtma bekor qilinadi, tovar omborga qaytadi. Davom etamizmi?" @endif>
                            {{ $to->label() }}
                        </button>
                    @empty
                        <span class="pos-muted">{{ __('Xodim tugmalari yo\'q (kuryer yoki kassa qadami kerak).') }}</span>
                    @endforelse
                </div>

                {{-- Kuryer --}}
                <h3 class="pos-h2" style="font-size:1rem">{{ __('Kuryer') }}</h3>
                <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin-bottom:.6rem">
                    <select class="pos-search" wire:model.live="courierId" style="min-width:14rem">
                        <option value="">{{ __('Kuryerni tanlang') }}</option>
                        @foreach ($this->couriers as $courier)
                            <option value="{{ $courier->id }}">
                                {{ $courier->user?->name ?? '#'.$courier->id }}
                                ({{ $courier->on_shift ? ($courier->on_pause ? 'pauzada' : 'smenada') : 'smenada emas' }})
                            </option>
                        @endforeach
                    </select>
                    <button type="button" class="pos-btn pos-btn-green" wire:click="startShift">{{ __('Smenaga qo\'yish') }}</button>
                    <button type="button" class="pos-btn pos-btn-ghost" wire:click="endShift" wire:confirm="Kuryer smenasi tugatiladi. Davom etamizmi?">{{ __('Smenani tugatish') }}</button>
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:1rem">
                    @if ($order->status === \App\Enums\OrderStatus::Ready && $order->courier_id === null)
                        <button type="button" class="pos-btn pos-btn-green" wire:click="takeOrder">{{ __('Kuryer oladi') }}</button>
                    @endif

                    @if (app(\App\Services\Couriers\OrderAssignmentService::class)->canAssign($order))
                        <button type="button" class="pos-btn pos-btn-blue" wire:click="assignCourier">{{ __('Kuryer biriktirish') }}</button>
                    @endif

                    @if (app(\App\Services\Couriers\OrderAssignmentService::class)->canUnassign($order))
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="unassignCourier" wire:confirm="Kuryer olib tashlanadi. Davom etamizmi?">{{ __('Kuryerni olib tashlash') }}</button>
                    @endif

                    @if ($order->courier_id !== null && $order->status === \App\Enums\OrderStatus::Assigned)
                        <button type="button" class="pos-btn pos-btn-green" wire:click="advanceOrder">{{ __('Yo\'lga chiqdi') }}</button>
                    @endif

                    @if ($order->courier_id !== null && $order->status === \App\Enums\OrderStatus::OnTheWay)
                        <button type="button" class="pos-btn pos-btn-green" wire:click="advanceOrder">{{ __('Yetib keldi') }}</button>
                    @endif

                    @if ($order->courier_id !== null && $order->status === \App\Enums\OrderStatus::Arrived)
                        <button type="button" class="pos-btn pos-btn-green" wire:click="collectCash">{{ __('Pul olindi (topshirdi)') }}</button>
                    @endif
                </div>

                @if ($order->courier_id !== null && in_array($order->status, [\App\Enums\OrderStatus::OnTheWay, \App\Enums\OrderStatus::Arrived], true))
                    <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin-bottom:1rem">
                        <select class="pos-search" wire:model="failReason" style="min-width:12rem">
                            @foreach ($this->failReasons() as $reason)
                                <option value="{{ $reason }}">{{ __('courier.failed.'.$reason) }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="failOrder" wire:confirm="Buyurtma 'Yetkazilmadi' deb belgilanadi. Davom etamizmi?">{{ __('Yetkazilmadi') }}</button>
                    </div>
                @endif

                {{-- Kassa --}}
                @if (app(\App\Services\Orders\CashierService::class)->canConfirm($order))
                    <h3 class="pos-h2" style="font-size:1rem">{{ __('Kassa') }}</h3>
                    <div style="margin-bottom:1rem">
                        <button type="button" class="pos-btn pos-btn-green" wire:click="confirmPayment" wire:confirm="Pul olinganini tasdiqlaysizmi? Buyurtma yakunlanadi.">{{ __('Summani tasdiqlash') }}</button>
                    </div>
                @endif

                {{-- O'tkazib yuborish --}}
                @if (count($this->forceTargets) > 0)
                    <h3 class="pos-h2" style="font-size:1rem">{{ __('Ketma-ketlikni o\'tkazib yuborish') }}</h3>
                    <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
                        <select class="pos-search" wire:model="forceTo" style="min-width:12rem">
                            <option value="">{{ __('Holatni tanlang') }}</option>
                            @foreach ($this->forceTargets as $to)
                                <option value="{{ $to->value }}">{{ $to->label() }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="forceMove" wire:confirm="Ketma-ketlik o'tkazib yuboriladi. Davom etamizmi?">{{ __('Majburan o\'tkazish') }}</button>
                    </div>
                    <p class="pos-muted">{{ __('Faqat test uchun: yakuniy holatdan chiqib bo\'lmaydi, topshirilganni bekor qilib bo\'lmaydi.') }}</p>
                @endif
            </section>
        @endif
    </div>
</x-filament-panels::page>
