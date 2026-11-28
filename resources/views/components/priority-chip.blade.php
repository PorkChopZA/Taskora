{{--
    A card's priority as a small pastel chip (ADR-20). In lists only priorities that stand out are shown
    (not Medium); pass always to show every level, as the card drawer does.
--}}
@props(['priority', 'always' => false])

@if ($always || $priority->standsOut())
    <span {{ $attributes->class(['inline-flex shrink-0 items-center rounded-full px-1.5 py-0.5 text-xxs font-medium', $priority->chipClasses()]) }}>
        <span class="sr-only">Priority: </span>{{ $priority->label() }}
    </span>
@endif
