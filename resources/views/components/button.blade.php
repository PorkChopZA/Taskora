{{--
    Button in the dashboard-ui styles (ADR-4).
    Variants: "primary" (filled accent), "outline" (bordered, the default) and "icon" (32px square, no border).
    Sizes: "md" (32px high, top bar) and "sm" (compact, card headers). Pass href to render a link.
--}}
@props(['type' => 'button', 'href' => null, 'variant' => 'outline', 'size' => 'md'])

@php
    $classes = [
        'inline-flex shrink-0 items-center justify-center gap-1 rounded-lg text-xs transition-colors duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-60',
        'h-8 px-2' => $variant !== 'icon' && $size === 'md',
        'px-2 py-1' => $variant !== 'icon' && $size === 'sm',
        'size-8' => $variant === 'icon',
        'bg-primary text-white hover:bg-primary/90' => $variant === 'primary',
        'border border-line hover:bg-surface-muted' => $variant === 'outline',
        'hover:bg-surface-muted' => $variant === 'icon',
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
