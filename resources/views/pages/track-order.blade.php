<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>{{ __('courier_location.track_title') }} · {{ $order->number }}</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <style>
        html, body { height: 100%; margin: 0; font: 15px/1.4 system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; background: #0f1115; color: #f2f4f7; }
        .tr-head { position: absolute; z-index: 500; left: .75rem; right: .75rem; top: calc(.75rem + env(safe-area-inset-top)); padding: .75rem 1rem; border-radius: 1rem; background: rgb(15 17 21 / .9); box-shadow: 0 .5rem 1.5rem rgb(0 0 0 / .35); }
        .tr-head b { display: block; font-size: 1.05rem; }
        .tr-head span { display: block; color: #a8b0bd; font-size: .85rem; }
        #track-map { position: absolute; inset: 0; }
    </style>
</head>
<body>
    <div id="track-map"
         data-position-url="{{ $positionUrl }}"
         data-position='@json($position)'
         data-label-courier="{{ __('courier_location.courier') }}"
         data-label-you="{{ __('courier_location.you') }}"></div>

    <div class="tr-head" role="status" aria-live="polite">
        <b>{{ __('courier_location.track_title') }} · {{ $order->number }}</b>
        <span id="track-eta" data-template="{{ __('courier_location.track_eta', ['time' => ':time']) }}" data-route-template="{{ __('courier_location.track_route', ['min' => ':min', 'km' => ':km']) }}"></span>
        <span id="track-state"
              data-waiting="{{ __('courier_location.track_waiting') }}"
              data-closed="{{ __('courier_location.track_closed') }}"
              data-updated="{{ __('courier_location.track_updated', ['time' => ':time']) }}"></span>
    </div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script src="{{ asset('js/pages/track-order.js') }}"></script>
</body>
</html>
