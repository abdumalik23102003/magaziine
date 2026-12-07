{{-- Interfeys tili tanlagichi: har kim (mehmon ham) o'z tilini tanlaydi. --}}
<form method="POST" action="{{ route('locale.update') }}" class="inline-flex items-center gap-0.5 rounded-full border border-border-glass bg-surface-carbon/70 p-0.5" aria-label="{{ __('Til / Язык / Language') }}">
    @csrf
    @foreach (['uz' => 'UZ', 'ru' => 'RU', 'en' => 'EN'] as $code => $label)
        <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}"
                aria-pressed="{{ app()->getLocale() === $code ? 'true' : 'false' }}"
                class="px-2 py-0.5 rounded-full font-mono text-[10px] font-bold tracking-wider transition-colors {{ app()->getLocale() === $code ? 'bg-primary text-surface-obsidian' : 'text-zinc-400 hover:text-text-crisp' }}">{{ $label }}</button>
    @endforeach
</form>
