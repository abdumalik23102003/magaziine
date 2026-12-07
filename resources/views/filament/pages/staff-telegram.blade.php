<x-filament-panels::page>
    <div class="fi-section" style="padding:1rem;border-radius:.75rem;display:flex;flex-direction:column;gap:.75rem;max-width:42rem">
        @if ($this->staff?->staff_telegram_id)
            <p>
                <x-filament::badge color="success">{{ __('Ulangan') }}</x-filament::badge>
                @if ($this->staff->staff_telegram_username)
                    <strong>{{ '@'.$this->staff->staff_telegram_username }}</strong>
                @endif
            </p>
            <p style="font-size:.85rem;opacity:.75">{{ __('Botda /staff buyrug\'i bilan xodim menyusini oching.') }}</p>
        @else
            <p>
                <x-filament::badge color="gray">{{ __('Ulanmagan') }}</x-filament::badge>
            </p>
            <p style="font-size:.85rem;opacity:.75">
                {{ __('«Kod yaratish» ni bosing, havolani o\'zingizning Telegramingizda oching va botda Start ni bosing. Havola 10 daqiqa amal qiladi va bir marta ishlaydi.') }}
            </p>
        @endif

        @if ($link)
            <div style="padding:.75rem;border-radius:.5rem;background:rgba(127,127,127,.12)">
                <p style="font-size:.8rem;opacity:.7;margin-bottom:.25rem">{{ __('Bir martalik havola (hech kimga yubormang):') }}</p>
                <code style="word-break:break-all;user-select:all">{{ $link }}</code>
            </div>
        @endif

        <p style="font-size:.8rem;opacity:.7">
            {{ __('Bu Telegram mijoz hisobingizdan alohida: xodim hisobi mijoz sifatida botga kirmaydi.') }}
        </p>
    </div>
</x-filament-panels::page>
