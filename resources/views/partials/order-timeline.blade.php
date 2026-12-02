{{-- Buyurtma yo'li (sayt). --}}
@php($timeline = \App\Support\OrderTimeline::for($order))
<section class="dark-glass-card rounded-3xl p-6 mb-8">
    @if ($timeline['closed'])
        <p class="mb-4 font-display font-bold text-red-300">{{ $timeline['closed']['label'] }} <span class="font-mono text-xs text-text-muted">{{ $timeline['closed']['at'] }}</span></p>
    @endif

    <ol class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ($timeline['steps'] as $step)
            <li class="rounded-2xl border p-3 {{ $step['done'] ? 'border-primary/40 bg-primary/10 text-text-crisp' : 'border-border-glass text-text-muted' }}" @if ($step['current']) aria-current="step" @endif>
                <i class="bi {{ $step['icon'] }} text-lg {{ $step['done'] ? 'text-primary' : '' }}" aria-hidden="true"></i>
                <p class="text-xs font-bold">{{ $step['label'] }}</p>
                <p class="text-[11px] font-mono text-text-muted">{{ $step['at'] ?? '—' }}</p>
            </li>
        @endforeach
    </ol>

    @if ($timeline['eta'] || $timeline['courier'])
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border-glass pt-4 text-sm">
            @if ($timeline['courier'])
                <p class="text-text-crisp"><span class="text-text-muted">{{ __('timeline.courier') }}:</span> <b>{{ $timeline['courier']['name'] }}</b>
                    <a href="tel:{{ $timeline['courier']['tel'] }}" class="ml-2 font-mono text-primary hover:underline">{{ $timeline['courier']['phone'] }}</a></p>
            @endif
            @if ($timeline['eta'])
                <p class="font-mono text-primary">{{ __('timeline.eta', ['time' => $timeline['eta']]) }}</p>
            @endif
            @if ($timeline['location_url'])
                <a href="{{ $timeline['location_url'] }}" target="_blank" rel="noopener" class="rounded-full bg-primary px-5 py-2 font-display text-xs font-bold uppercase tracking-wider text-black">{{ __('timeline.where') }}</a>
            @endif
        </div>
    @endif
</section>
