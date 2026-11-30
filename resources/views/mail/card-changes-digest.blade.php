<x-mail::message>
# Changes to a card you follow

**{{ $cardTitle }}** in {{ $boardName }} ({{ $clientName }}), now in {{ $swimlaneName }}:

@foreach ($changes as $change)
- {{ $change['at'] }}: {{ $change['who'] }} {{ $change['what'] }}
@endforeach

<x-mail::button :url="$cardUrl">
Open the card
</x-mail::button>

You get this email because you follow this card. Changes are collected for 15 minutes and sent together. To stop, open the card and choose Unfollow.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
