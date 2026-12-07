@extends('tma.layout')

@section('title', 'Support')
@section('back', route('tma.profile'))

@section('content')
<div id="tma-support"
     data-show="{{ route('support.chat.show', [], false) }}"
     data-messages="{{ route('support.chat.messages', [], false) }}"
     data-send="{{ route('support.chat.store', [], false) }}"
     data-close="{{ route('support.chat.close', [], false) }}"
     data-every="{{ (int) config('support.polling.open') }}">
    <h1>{{ __('Support') }}</h1>
    <p id="tma-support-hint" class="note" hidden>{{ __('We are offline right now. Write anyway and we will answer soon.') }}</p>
    <p id="tma-support-empty" class="muted small">{{ __('Ask us anything about your order. Replies appear here and in the bot.') }}</p>
    <div id="tma-messages" class="chat" aria-live="polite"></div>

    <form id="tma-support-form" class="panel">
        <label class="field"><span>{{ __('Your message') }}</span>
            <textarea name="body" rows="2" maxlength="{{ (int) config('support.max_length') }}" required></textarea>
        </label>
        <button type="submit" class="btn btn-block"><i class="bi bi-send" aria-hidden="true"></i> {{ __('Send') }}</button>
    </form>
    <button type="button" id="tma-support-close" class="btn btn-ghost btn-block" hidden>{{ __('Close this chat') }}</button>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/pages/tma-support.js') }}"></script>
@endpush
