<x-mail::message>
# You have a response to your comment request

{{ $recipientEmail }} responded to your request on **{{ $cardTitle }}** in {{ $boardName }} ({{ $clientName }}).

You asked:

@foreach ($reasonLines as $line)
> {{ $line }}
@endforeach

Their response:

@foreach ($commentLines as $line)
> {{ $line }}
@endforeach

<x-mail::button :url="$cardUrl">
Open the card
</x-mail::button>

They could comment only once, so the card is now read-only for them.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
