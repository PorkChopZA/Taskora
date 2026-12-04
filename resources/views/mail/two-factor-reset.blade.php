<x-mail::message>
# Your two-factor authentication was reset

{{ $resetByName }}, an administrator in {{ $clientName }}, reset two-factor authentication on your {{ config('app.name') }} account. You have been signed out everywhere, and your old authenticator code and recovery codes no longer work.

@if ($mustSetUp)
The next time you sign in, you'll be asked to set it up again with your authenticator app.
@else
You can set it up again from your Account page after you sign in.
@endif

<x-mail::button :url="$signInUrl">
Sign in
</x-mail::button>

If you didn't ask for this, tell {{ $resetByName }} or contact support straight away.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
