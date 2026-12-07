@php($history = app(\App\Services\Orders\OrderEditHistory::class)->for($order))
@if ($history->isNotEmpty())
    <div class="border-t border-border-glass pt-4">
        <p class="text-[10px] font-mono font-bold uppercase tracking-widest text-primary">{{ __('checkout.order.changes') }}</p>
        <ul class="mt-1 space-y-1 text-xs text-text-muted">
            @foreach ($history as $entry)
                <li><span class="font-mono">{{ $entry['at']->translatedFormat('d M, H:i') }}</span> · {{ $entry['text'] }}</li>
            @endforeach
        </ul>
    </div>
@endif
