@php($history = app(\App\Services\Orders\OrderEditHistory::class)->for($order))
@if ($history->isNotEmpty())
    <div class="panel">
        <h2 style="margin-top: 0">{{ __('Changes') }}</h2>
        @foreach ($history as $entry)
            <p class="muted small" style="margin:.2rem 0">{{ $entry['at']->format('d M, H:i') }} · {{ $entry['text'] }}</p>
        @endforeach
    </div>
@endif
