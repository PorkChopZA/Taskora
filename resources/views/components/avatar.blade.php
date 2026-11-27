{{--
    Round avatar showing initials (no photos yet). Sizes: "xs" 20px (stacks), "md" 36px, "lg" 40px.
    Pass stacked to add the white outline used in overlapping avatar groups.
--}}
@props(['name', 'size' => 'md', 'stacked' => false])

@php
    $initials = collect(preg_split('/\s+/', trim($name)))
        ->filter()
        ->take(2)
        ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
        ->implode('');
@endphp

<span
    {{ $attributes->class([
        'inline-flex shrink-0 items-center justify-center rounded-full bg-primary/15 font-semibold text-primary',
        'size-5 text-[0.5rem]' => $size === 'xs',
        'size-9 text-xs' => $size === 'md',
        'size-10 text-sm' => $size === 'lg',
        'outline-2 outline-white' => $stacked,
    ]) }}
    title="{{ $name }}"
>
    <span aria-hidden="true">{{ $initials }}</span>
    <span class="sr-only">{{ $name }}</span>
</span>
