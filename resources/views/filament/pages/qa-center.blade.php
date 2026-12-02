<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    <div class="pos">
        <section class="pos-panel">
            <div class="pos-panel-head">
                <div>
                    <h2 class="pos-h2">Kim sifatida kirish</h2>
                    <p class="pos-muted">
                        "Shu brauzerda" tugmasi sizni mijoz/kuryer qiladi (qizil lentadagi "Chiqish" admin hisobingizni qaytaradi).
                        Bir vaqtda bir necha oyna kerak bo'lsa, "Havola" ni inkognito oynada oching.
                        Telegram xabarlari: {{ config('qa.fake_telegram') ? 'haqiqiy Telegramga ketmaydi (QA jurnali)' : 'HAQIQIY Telegramga ketadi!' }}
                    </p>
                </div>
                <input type="search" class="pos-search" placeholder="Ism, email yoki telefon" wire:model.live.debounce.400ms="search">
            </div>

            @forelse ($this->people as $person)
                @php($isCourier = $person->courier !== null)
                <div class="pos-courier" wire:key="qa-{{ $person->id }}">
                    <span class="pos-avatar">{{ mb_strtoupper(mb_substr($person->name ?? '?', 0, 1)) }}</span>
                    <div class="pos-courier-info">
                        <b>{{ $person->name }}</b>
                        <span class="pos-muted">
                            {{ $person->email ?? $person->phone ?? '#'.$person->id }}
                            @if ($isCourier) · <span class="pos-green">kuryer</span> @endif
                            @if ($person->telegram_id) · Telegram ulangan @endif
                        </span>
                    </div>

                    <div style="display:flex;flex-wrap:wrap;gap:.4rem">
                        <button type="button" class="pos-btn pos-btn-blue" wire:click="openAs({{ $person->id }}, 'customer')">Mijoz sifatida</button>
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="link({{ $person->id }}, 'customer')">Havola (mijoz)</button>

                        @if ($isCourier)
                            <button type="button" class="pos-btn pos-btn-green" wire:click="openAs({{ $person->id }}, 'courier')">Kuryer sifatida</button>
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="link({{ $person->id }}, 'courier')">Havola (kuryer)</button>
                        @else
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="makeCourier({{ $person->id }})" wire:confirm="Bu odamni kuryer qilamizmi?">Kuryer qilish</button>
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
                <p class="pos-muted">Hech kim topilmadi.</p>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
