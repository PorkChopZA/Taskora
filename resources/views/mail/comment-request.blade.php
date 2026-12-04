<x-mail::message>
# {{ $senderName }} asks for your comment

{{ $senderName }} from {{ $clientName }} would like your comment on a card. Their reason:

@foreach ($reasonLines as $line)
> {{ $line }}
@endforeach

<x-mail::button :url="$cardUrl">
View the card
</x-mail::button>

**You can add one comment.** After you send it, the card is read-only for you. The link works until {{ $expiresAt->utc()->format('j F Y') }}.

You don't need an account. If you weren't expecting this, you can ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
