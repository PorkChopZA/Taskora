<x-mail::message>
# A support ticket is assigned to you

{{ $assignedByName }} assigned ticket #{{ $number }}, **{{ $subject }}** from {{ $clientName }}, to you. Replies from the client now come to you.

<x-mail::button :url="$ticketUrl">
Open the ticket
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
