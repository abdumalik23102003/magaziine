<x-mail::message>
# {{ __('account.mail.changed_title') }}

{{ __('account.mail.changed_intro', ['app' => config('app.name'), 'email' => $newEmail]) }}

{{ __('account.mail.changed_outro') }}

{{ __('account.mail.thanks') }}<br>
{{ config('app.name') }}
</x-mail::message>
