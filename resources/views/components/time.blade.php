{{--
    A moment in time, shown in the signed-in user's time zone (ADR-10), or UTC with a label when nobody is
    signed in. Pass relative to show "5 minutes ago" with the full time as a tooltip.
--}}
@props(['at', 'format' => 'j M Y, H:i', 'relative' => false])

@php
    $user = auth()->user();
    $local = $user ? $user->localTime($at) : Carbon\CarbonImmutable::instance($at)->utc();
    $full = $local->format('j M Y, H:i').($user ? '' : ' UTC');
@endphp

<time datetime="{{ $at->toIso8601String() }}" @if ($relative) title="{{ $full }}" @endif {{ $attributes }}>{{ $relative ? $at->diffForHumans(short: true) : $local->format($format).($user || ! str_contains($format, 'H') ? '' : ' UTC') }}</time>
