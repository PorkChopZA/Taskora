{{-- One sidebar entry. $item: ['label', 'icon', 'route' => ?string, 'active' => ?string route pattern, 'count' => ?int badge, 'countLabel' => ?string for screen readers]. --}}
@props(['item'])

@php
    $isActive = $item['route'] && request()->routeIs($item['active'] ?? $item['route']);
    $classes = 'flex items-center gap-2 px-6 py-2 transition-[padding,color] duration-200';
@endphp

@if ($item['route'])
    <a
        href="{{ route($item['route']) }}"
        @class([$classes, 'text-primary' => $isActive, 'hover:px-8 hover:text-ink' => ! $isActive])
        @if ($isActive) aria-current="page" @endif
    >
        <x-icon :name="$item['icon']" class="size-4" />
        {{ $item['label'] }}
        @if (($item['count'] ?? 0) > 0)
            <span class="ms-auto rounded-full bg-primary px-1.5 py-0.5 text-xxs font-semibold text-white">{{ $item['count'] }}<span class="sr-only"> {{ $item['countLabel'] ?? 'new' }}</span></span>
        @endif
    </a>
@else
    <span class="{{ $classes }} opacity-60" aria-disabled="true" title="Coming soon">
        <x-icon :name="$item['icon']" class="size-4" />
        {{ $item['label'] }}
    </span>
@endif
