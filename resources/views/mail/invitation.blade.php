<x-mail::message>
# You're invited to {{ $clientName }}

{{ $inviterName ?? 'Someone' }} has invited you to join **{{ $clientName }}** on {{ config('app.name') }} as {{ $roleLabel === 'Administrator' ? 'an administrator' : 'a member' }}.

<x-mail::button :url="$acceptUrl">
Accept the invitation
</x-mail::button>

The link works once and expires on {{ $expiresAt->format('j F Y') }}. If you weren't expecting this, you can ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
