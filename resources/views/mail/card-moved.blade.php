<x-mail::message>
# A card you follow moved

{{ $movedByName }} moved **{{ $cardTitle }}** from {{ $fromSwimlane }} to **{{ $toSwimlane }}**.

- Board: {{ $boardName }}
- Client: {{ $clientName }}

<x-mail::button :url="$cardUrl">
Open the card
</x-mail::button>

You get this email because you follow this card. To stop, open the card and choose Unfollow.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
