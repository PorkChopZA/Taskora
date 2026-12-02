<x-mail::message>
# New reply on support ticket #{{ $number }}

{{ $authorName }} at {{ $clientName }} commented on **{{ $subject }}**:

@foreach ($commentLines as $line)
> {{ $line }}
@endforeach

<x-mail::button :url="$ticketUrl">
Open the ticket
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
