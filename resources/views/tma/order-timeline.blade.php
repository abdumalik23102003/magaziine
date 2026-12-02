{{-- Buyurtma yo'li (Mini App), foydalanuvchi tilida. --}}
@php($locale = in_array(auth()->user()?->locale, (array) config('telegram.locales'), true) ? auth()->user()->locale : null)
@php($timeline = \App\Support\OrderTimeline::for($order, $locale))
<div class="panel">
    @if ($timeline['closed'])
        <p><b>{{ $timeline['closed']['label'] }}</b> <span class="muted small">{{ $timeline['closed']['at'] }}</span></p>
    @endif

    <ol class="timeline">
        @foreach ($timeline['steps'] as $step)
            <li @class(['done' => $step['done']])><i class="bi {{ $step['icon'] }}" aria-hidden="true"></i>{{ $step['label'] }}@if ($step['at'])<br><span class="muted small">{{ $step['at'] }}</span>@endif</li>
        @endforeach
    </ol>

    @if ($timeline['eta'])
        <p>⏱ {{ __('timeline.eta', ['time' => $timeline['eta']], $locale) }}</p>
    @endif

    @if ($timeline['courier'])
        <p>{{ __('timeline.courier', [], $locale) }}: <b>{{ $timeline['courier']['name'] }}</b></p>
        <a href="tel:{{ $timeline['courier']['tel'] }}" class="btn btn-block"><i class="bi bi-telephone" aria-hidden="true"></i> {{ $timeline['courier']['phone'] }}</a>
    @endif

    @if ($timeline['location_url'])
        <a href="{{ $timeline['location_url'] }}" target="_blank" rel="noopener" class="btn btn-soft btn-block"><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ __('timeline.where', [], $locale) }}</a>
    @endif
</div>
