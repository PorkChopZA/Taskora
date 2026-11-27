<x-mail::message>
# You've been assigned a card

{{ $assignedByName }} assigned you to **{{ $cardTitle }}** in {{ $clientName }}.

- Board: {{ $boardName }}
- Swimlane: {{ $swimlaneName }}
- Due: {{ $dueOn?->format('j F Y') ?? 'no due date' }}

<x-mail::button :url="$cardUrl">
Open the card
</x-mail::button>

You'll also find it under My tasks in {{ config('app.name') }}.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
