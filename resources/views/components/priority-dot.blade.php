{{--
    A card's priority as a solid pastel dot, with the level in a tooltip and for screen readers (ADR-20).
    Medium isn't marked in lists, so it shows nothing unless always is passed.
--}}
@props(['priority', 'always' => false])

@if ($always || $priority->standsOut())
    <span {{ $attributes->class(['inline-block size-2.5 shrink-0 rounded-full', $priority->dotClasses()]) }} title="{{ $priority->label() }} priority" data-priority="{{ $priority->value }}">
        <span class="sr-only">{{ $priority->label() }} priority</span>
    </span>
@endif
