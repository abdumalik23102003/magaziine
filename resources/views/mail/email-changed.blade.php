<x-mail::message>
# Your email was changed

The email address of your {{ config('app.name') }} account was changed to **{{ $newEmail }}**.

If this was you, no action is needed. If it was not you, sign in and secure your account right away, or contact support.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
