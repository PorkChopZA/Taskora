<x-mail::message>
# New support ticket #{{ $number }}

{{ $openerName }} at {{ $clientName }} opened a support ticket.

**{{ $subject }}** ({{ $category }})

@foreach ($messageLines as $line)
> {{ $line }}
@endforeach

<x-mail::button :url="$ticketUrl">
Open the ticket
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
