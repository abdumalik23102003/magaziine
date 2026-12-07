<x-mail::message>
# {{ __('account.mail.code_title') }}

{{ __('account.mail.code_intro', ['app' => config('app.name')]) }}

<x-mail::panel>
{{ $code }}
</x-mail::panel>

{{ __('account.mail.code_outro', ['minutes' => $minutes]) }}

{{ __('account.mail.thanks') }}<br>
{{ config('app.name') }}
</x-mail::message>
