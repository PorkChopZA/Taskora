<x-mail::message>
# New comment on a card you follow

{{ $authorName }} commented on **{{ $cardTitle }}** in {{ $boardName }} ({{ $clientName }}):

@foreach ($commentLines as $line)
> {{ $line }}
@endforeach

<x-mail::button :url="$cardUrl">
Reply on the card
</x-mail::button>

You get this email because you follow this card. To stop, open the card and choose Unfollow.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
