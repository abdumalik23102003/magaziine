@php($courier = request()->attributes->get('courier'))
@if ($courier)
    @php($tz = (string) config('support.hours.timezone', 'Asia/Tashkent'))
    @if (session('shift_summary'))
        @php($summary = session('shift_summary'))
        <div class="panel cr-summary">
            <h2 style="margin-top: 0">{{ __('courier.shift.summary_title') }}</h2>
            <div class="row"><span class="muted">{{ __('courier.shift.summary_time') }}</span><span>{{ $summary['started_at'] }} – {{ $summary['ended_at'] }}</span></div>
            <div class="row"><span class="muted">{{ __('courier.shift.summary_orders') }}</span><b>{{ $summary['orders'] }}</b></div>
            <div class="row"><span class="muted">{{ __('courier.shift.summary_collected') }}</span><b>{{ \App\Support\CourierText::money($summary['collected']) }}</b></div>
            @isset($summary['debt'])
                <div class="row"><span class="muted">{{ __('custody.shift_debt') }}</span><b>{{ \App\Support\CourierText::money($summary['debt']) }}</b></div>
            @endisset
            <div class="row total"><span>{{ __('courier.shift.summary_hand_over') }}</span><span>{{ \App\Support\CourierText::money($summary['to_hand_over']) }}</span></div>
        </div>
    @endif

    <div class="panel cr-bar">
        <div>
            @if (! $courier->on_shift)
                <span class="cr-state off">{{ __('courier.shift.off') }}</span>
            @elseif ($courier->on_pause)
                <span class="cr-state pause">{{ __('courier.shift.paused_label') }}</span>
            @else
                <span class="cr-state on">{{ __('courier.shift.on') }}</span>
            @endif
            @if ($courier->on_shift && $courier->shift_started_at)
                <span class="muted small">{{ __('courier.shift.since', ['time' => \Illuminate\Support\Carbon::parse($courier->shift_started_at)->timezone($tz)->format('H:i')]) }}</span>
            @endif
        </div>

        <div class="cr-actions">
            @if (! $courier->on_shift)
                <form method="POST" action="{{ route('courier.shift.start') }}" data-once>
                    @csrf
                    <button type="submit" class="btn">{{ __('courier.shift.start') }}</button>
                </form>
            @else
                @if ($courier->on_pause)
                    <form method="POST" action="{{ route('courier.shift.resume') }}" data-once>
                        @csrf
                        <button type="submit" class="btn btn-soft">{{ __('courier.shift.resume') }}</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('courier.shift.pause') }}" data-once>
                        @csrf
                        <button type="submit" class="btn btn-soft">{{ __('courier.shift.pause') }}</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('courier.shift.end') }}" data-confirm="{{ __('courier.shift.end_confirm') }}">
                    @csrf
                    <button type="submit" class="btn btn-danger">{{ __('courier.shift.end') }}</button>
                </form>
            @endif
        </div>
    </div>
@endif
