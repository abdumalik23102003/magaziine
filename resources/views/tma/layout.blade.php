<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dark" data-tone="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="tg-user-id" content="{{ auth()->user()?->telegram_id }}">
    <title>@yield('title', 'FoodMart')</title>
    <script src="https://telegram.org/js/telegram-web-app.js?64"></script>
    {{-- Sayt bilan bir xil mavzu va shriftlar. Birinchi ochilishda Telegram yorug' bo'lsa, och yashil mavzu. --}}
    <script src="{{ asset('js/prefs.js') }}"></script>
    <script>
        (function () {
            var tg = window.Telegram && window.Telegram.WebApp;
            var saved = null;
            try { saved = localStorage.getItem('fm_prefs'); } catch (e) { /* bloklangan */ }
            if (!saved && tg && tg.initData && tg.colorScheme === 'light') window.FoodMartPrefs.set('theme', 'mint');
        })();
    </script>
    <link href="https://fonts.googleapis.com" rel="preconnect">
    <link href="https://fonts.gstatic.com" rel="preconnect" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@300..700&family=Hanken+Grotesk:wght@300..800&family=Inter:wght@400;500;600;700&family=Lora:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;700&family=Atkinson+Hyperlegible:wght@400;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@300..700&family=Hanken+Grotesk:wght@300..800&family=Inter:wght@400;500;600;700&family=Lora:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;700&family=Atkinson+Hyperlegible:wght@400;700&display=swap" rel="stylesheet"></noscript>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet"></noscript>
    <link rel="stylesheet" href="{{ asset('css/themes.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tma.css') }}">
</head>
<body data-login="{{ route('tma.login') }}" data-back="@yield('back')" @hasSection('bare') data-bare @endif>
    <div class="kinetic-ambient-1" aria-hidden="true"></div>
    <div class="kinetic-ambient-2" aria-hidden="true"></div>

    <main class="page">
        @if (session('status'))
            <p class="note" role="status">{{ session('status') }}</p>
        @endif
        @foreach ($errors->all() as $error)
            <p class="note note-error" role="alert">{{ $error }}</p>
        @endforeach

        @yield('content')
    </main>

    @includeIf('qa.banner')

    <div id="tma-toast" class="toast" role="status" hidden></div>

    @unless (View::hasSection('bare'))
        @includeIf('tma.nav')
    @endunless

    <script>window.FM_CURRENCY = {suffix: @json(\App\Support\Money::suffix()), free: @json(__('money.free'))};</script>
    <script src="{{ asset('js/money.js') }}"></script>
    <script>window.FM_I18N = {locale: @json(app()->getLocale()), t: @json(__('js'))};</script>
    <script src="{{ asset('js/i18n.js') }}"></script>
    <script src="{{ asset('js/pages/tma.js') }}"></script>
    @include('partials.live')
    @stack('scripts')
</body>
</html>
