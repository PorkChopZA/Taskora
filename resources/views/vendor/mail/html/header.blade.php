{{-- Mail header with the Taskboard logo (ADR-28). A PNG, because many email programs don't show SVG. --}}
@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset('images/taskboard-logo-email.png') }}" class="logo" width="48" height="48" alt="">
<br>
{!! $slot !!}
</a>
</td>
</tr>
