<x-mail::message>
# {{ $clientName }}: your plan

@foreach ($lines as $line)
{{ $line }}

@endforeach
<x-mail::button :url="$planUrl">
Open the Plan page
</x-mail::button>

You get this email because you are an administrator of {{ $clientName }}.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
