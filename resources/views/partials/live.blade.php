@if (\App\Support\Live::enabled())
    <script>window.MAG_LIVE = @json(\App\Support\Live::clientConfig());</script>
    <script src="{{ asset('js/live.js') }}" defer></script>
    <script src="{{ asset('js/live-refresh.js') }}" defer></script>
@endif
