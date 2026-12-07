<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    <div class="pos">
        <section class="pos-panel">
            <div class="pos-panel-head">
                <div>
                    <h2 class="pos-h2">{{ __('Kim sifatida kirish') }}</h2>
                    <p class="pos-muted">
                        {{ __('"Shu brauzerda" tugmasi sizni mijoz/kuryer qiladi (qizil lentadagi "Chiqish" admin hisobingizni qaytaradi). Bir vaqtda bir necha oyna kerak bo\'lsa, "Havola" ni inkognito oynada oching. Telegram xabarlari: :value', ['value' => config('qa.fake_telegram') ? 'haqiqiy Telegramga ketmaydi (QA jurnali)' : 'HAQIQIY Telegramga ketadi!']) }}
                    </p>
                </div>
                <input type="search" class="pos-search" placeholder="{{ __('Ism, email yoki telefon') }}" wire:model.live.debounce.400ms="search">
            </div>

            @forelse ($this->people as $person)
                @php($isCourier = $person->courier !== null)
                <div class="pos-courier" wire:key="qa-{{ $person->id }}">
                    <span class="pos-avatar">{{ mb_strtoupper(mb_substr($person->name ?? '?', 0, 1)) }}</span>
                    <div class="pos-courier-info">
                        <b>{{ $person->name }}</b>
                        <span class="pos-muted">
                            {{ $person->email ?? $person->phone ?? '#'.$person->id }}
                            @if ($isCourier) · <span class="pos-green">{{ __('kuryer') }}</span> @endif
                            @if ($person->telegram_id) {{ __('· Telegram ulangan') }} @endif
                        </span>
                    </div>

                    <div style="display:flex;flex-wrap:wrap;gap:.4rem">
                        <button type="button" class="pos-btn pos-btn-blue" wire:click="openAs({{ $person->id }}, 'customer')">{{ __('Mijoz sifatida') }}</button>
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="link({{ $person->id }}, 'customer')">{{ __('Havola (mijoz)') }}</button>

                        @if ($isCourier)
                            <button type="button" class="pos-btn pos-btn-green" wire:click="openAs({{ $person->id }}, 'courier')">{{ __('Kuryer sifatida') }}</button>
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="link({{ $person->id }}, 'courier')">{{ __('Havola (kuryer)') }}</button>
                        @else
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="makeCourier({{ $person->id }})" wire:confirm="Bu odamni kuryer qilamizmi?">{{ __('Kuryer qilish') }}</button>
                        @endif
                    </div>

                    @foreach (['customer', 'courier'] as $role)
                        @if (isset($links[$person->id.':'.$role]))
                            <div style="flex-basis:100%;display:flex;gap:.4rem" x-data="{ copied: false }">
                                <input type="text" readonly class="pos-search" style="flex:1" value="{{ $links[$person->id.':'.$role] }}" onclick="this.select()">
                                <button type="button" class="pos-btn pos-btn-ghost"
                                    x-on:click="navigator.clipboard.writeText('{{ $links[$person->id.':'.$role] }}'); copied = true"
                                    x-text="copied ? 'Nusxalandi' : 'Nusxa'"></button>
                            </div>
                        @endif
                    @endforeach
                </div>
            @empty
                <p class="pos-muted">{{ __('Hech kim topilmadi.') }}</p>
            @endforelse
        </section>

        <section class="pos-panel" wire:poll.5s>
            <div class="pos-panel-head">
                <div>
                    <h2 class="pos-h2">{{ __('Bot xabarlari jurnali') }}</h2>
                    <p class="pos-muted">
                        @if (config('qa.fake_telegram'))
                            {{ __('Botdan chiqqan xabarlar haqiqiy Telegramga ketmaydi, shu yerda ko\'rinadi (har 5 soniyada yangilanadi).') }}
                        @else
                            {{ __('QA_FAKE_TELEGRAM o\'chiq: xabarlar haqiqiy Telegramga ketadi va bu yerda ko\'rinmaydi.') }}
                        @endif
                    </p>
                </div>
                <button type="button" class="pos-btn pos-btn-ghost" wire:click="clearOutbox" wire:confirm="Jurnal tozalanadi. Davom etamizmi?">{{ __('Tozalash') }}</button>
            </div>

            @forelse ($this->outbox as $message)
                <div class="pos-courier" wire:key="qa-msg-{{ $message['id'] }}">
                    <div class="pos-courier-info">
                        <b>{{ $message['to'] }}</b>
                        <span class="pos-muted">{{ $message['at'] }} · {{ $message['method'] }}</span>
                        <div style="white-space:pre-wrap">{{ $message['text'] }}</div>
                        @if ($message['buttons'] !== [])
                            <span class="pos-muted">{{ __('Tugmalar: :value', ['value' => implode(' | ', $message['buttons'])]) }}</span>
                        @endif
                    </div>
                </div>
            @empty
                <p class="pos-muted">{{ __('Hozircha xabar yo\'q.') }}</p>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
