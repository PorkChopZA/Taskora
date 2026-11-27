{{--
    Button in the dashboard-ui styles (ADR-4).
    Variants: "primary" (filled accent), "outline" (bordered, the default) and "icon" (32px square, no border).
    Sizes: "md" (36px high, 14px text, the default), "sm" (compact, 12px text, for card headers and lists)
    and "lg" (40px high, for full-width form buttons such as Sign in). Pass href to render a link.
--}}
@props(['type' => 'button', 'href' => null, 'variant' => 'outline', 'size' => 'md'])

@php
    // A colour passed in (for example text-danger on Archive) wins over the variant's default text colour.
    $hasTextColour = preg_match('/(^|\s)text-(danger|primary|success|warning|white|ink)(\s|$)/', (string) $attributes->get('class')) === 1;

    $classes = [
        'inline-flex shrink-0 items-center justify-center gap-1.5 rounded-lg font-medium transition-colors duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-60',
        'h-9 px-3 text-sm' => $variant !== 'icon' && $size === 'md',
        'h-10 px-4 text-sm font-semibold' => $variant !== 'icon' && $size === 'lg',
        'px-2.5 py-1 text-xs' => $variant !== 'icon' && $size === 'sm',
        'size-8' => $variant === 'icon',
        'bg-primary text-white hover:bg-primary/90' => $variant === 'primary',
        'border border-line bg-white hover:bg-surface-muted' => $variant === 'outline',
        'text-ink' => $variant === 'outline' && ! $hasTextColour,
        'hover:bg-surface-muted' => $variant === 'icon',
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
