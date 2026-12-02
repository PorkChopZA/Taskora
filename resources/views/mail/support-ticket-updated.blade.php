<x-mail::message>
@if ($status !== null)
# Your support ticket is now {{ $status->label() }}

Your ticket #{{ $number }}, **{{ $subject }}**, moved to **{{ $status->label() }}**.

@if ($status === App\Enums\TicketStatus::Completed)
We have finished with this ticket, so it takes no more comments. If you still need help, open a new ticket from the Support page.
@endif
@else
# The support team replied

The support team replied to your ticket #{{ $number }}, **{{ $subject }}**:

@foreach ($commentLines as $line)
> {{ $line }}
@endforeach
@endif

<x-mail::button :url="$ticketUrl">
Open the ticket
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
