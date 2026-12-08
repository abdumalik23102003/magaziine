<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="dark" data-tone="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="tg-user-id" content="{{ auth()->user()?->telegram_id }}">
    <title>@yield('title', __('courier.app.title'))</title>
    <script src="https://telegram.org/js/telegram-web-app.js?64"></script>
    <script src="{{ asset('js/prefs.js') }}"></script>
    <link href="https://fonts.googleapis.com" rel="preconnect">
    <link href="https://fonts.gstatic.com" rel="preconnect" crossorigin>
    <link href="https://cdn.jsdelivr.net" rel="preconnect" crossorigin>
    {{-- Shriftlar sahifa chiqishini to'smaydi: avval tizim shrifti, yuklangach almashadi. --}}
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@300..700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/themes.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tma.css') }}">
    <link rel="stylesheet" href="{{ asset('css/courier.css') }}">
</head>
@php($trackingCourier = request()->attributes->get('courier'))
@php($tracking = $trackingCourier !== null && \App\Models\Order::query()->where('courier_id', $trackingCourier->id)->whereIn('status', [\App\Enums\OrderStatus::OnTheWay->value, \App\Enums\OrderStatus::Arrived->value])->exists())
<body data-login="{{ route('tma.login') }}" data-back="@yield('back')" @hasSection('bare') data-bare @endif
      @if ($tracking) data-track-url="{{ route('courier.location') }}" @endif>
    @include('partials.demo.banner')
    <div class="kinetic-ambient-1" aria-hidden="true"></div>
    <div class="kinetic-ambient-2" aria-hidden="true"></div>

    <main class="page">
        @unless (View::hasSection('bare'))
            @includeIf('courier.shift-bar')
        @endunless

        @if (session('status'))
            <p class="note" role="status">{{ session('status') }}</p>
        @endif
        @foreach ($errors->all() as $error)
            <p class="note note-error" role="alert">{{ $error }}</p>
        @endforeach

        @yield('content')
    </main>

    @includeIf('qa.banner')
    @auth
        @include('partials.first-run', ['role' => 'courier'])
    @endauth

    <div id="tma-toast" class="toast" role="status" hidden></div>

    @unless (View::hasSection('bare'))
        @include('courier.nav')
    @endunless

    <script src="{{ asset('js/pages/tma.js') }}"></script>
    <script src="{{ asset('js/pages/courier-location.js') }}"></script>
    @include('partials.live')
    @stack('scripts')
</body>
</html>
