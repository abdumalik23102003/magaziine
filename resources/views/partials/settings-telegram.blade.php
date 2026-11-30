{{-- TELEGRAM: sayt hisobi, bot va Mini App bitta hisob bo'ladi --}}
<section class="dark-glass-card rounded-3xl p-6" id="telegram">
    <h2 class="font-display font-bold text-xl text-text-crisp"><i class="bi bi-telegram text-primary"></i> Telegram</h2>

    @error('telegram')
        <p class="mt-3 text-sm text-red-400" role="alert">{{ $message }}</p>
    @enderror

    @if ($user->telegram_id)
        <p class="mt-2 text-sm text-text-muted">
            Connected{{ $user->telegram_username ? ' as @'.$user->telegram_username : '' }}.
            Your cart, favorites and orders are the same on the website, in the bot and in the Mini App.
        </p>
    @elseif (! $user->hasRole(\App\Enums\UserRole::Customer))
        <p class="mt-2 text-sm text-text-muted">Staff and partner accounts sign in with email and password only. Use a customer account to connect Telegram.</p>
    @else
        <p class="mt-2 text-sm text-text-muted">Connect your Telegram to use one account on the website, in the bot and in the Mini App, and to get order updates.</p>

        @if (session('telegram_link'))
            <div class="mt-4 rounded-2xl border border-primary/30 bg-primary/10 p-4">
                <a href="{{ session('telegram_link') }}" target="_blank" rel="noopener" class="water-ripple-target inline-block rounded-full bg-primary px-5 py-2.5 font-display text-xs font-bold uppercase tracking-wider text-black">Open Telegram</a>
                <p class="mt-3 text-xs text-text-muted">Then press <b>Start</b> and confirm. The link works once, for 10 minutes. If the button does nothing, send this to the bot:</p>
                <code class="mt-1 block break-all text-xs text-text-crisp">{{ session('telegram_command') }}</code>
            </div>
        @endif

        <form method="POST" action="{{ route('settings.telegram.connect') }}" class="mt-4">
            @csrf
            <button type="submit" class="water-ripple-target rounded-full border border-primary/40 bg-primary/10 px-5 py-2.5 font-display text-xs font-bold uppercase tracking-wider text-primary transition-colors hover:bg-primary hover:text-black">{{ session('telegram_link') ? 'Get a new link' : 'Connect Telegram' }}</button>
        </form>
    @endif

    <form method="POST" action="{{ route('settings.telegram.update') }}" class="mt-5 flex flex-wrap items-center gap-4">
        @csrf
        @method('PUT')
        <label class="flex items-center gap-2 text-sm text-text-crisp">
            <input type="checkbox" name="telegram_notifications" value="1" @checked($user->telegram_notifications) class="h-4 w-4 rounded border-border-glass bg-surface-carbon text-primary">
            Order updates in Telegram
        </label>
        <label class="flex items-center gap-2 text-sm text-text-crisp">
            Bot language
            <select name="locale" class="rounded-xl border border-border-glass bg-surface-carbon py-1.5 pl-3 pr-8 text-sm text-text-crisp">
                @foreach (['uz' => "O'zbekcha", 'ru' => 'Русский', 'en' => 'English'] as $code => $name)
                    <option value="{{ $code }}" @selected(($user->locale ?? config('telegram.default_locale')) === $code)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="rounded-full border border-border-glass px-4 py-1.5 text-xs font-bold text-text-muted transition-colors hover:border-primary/40 hover:text-primary">Save</button>
    </form>

    @if ($user->telegram_id)
        <form method="POST" action="{{ route('settings.telegram.disconnect') }}" class="mt-4" onsubmit="return confirm('Disconnect Telegram from this account?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="rounded-full border border-red-400/40 px-4 py-1.5 text-xs font-bold text-red-300 transition-colors hover:bg-red-500/10">Disconnect Telegram</button>
        </form>
    @endif
</section>
