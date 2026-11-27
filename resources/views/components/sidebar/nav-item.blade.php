{{-- One sidebar entry. $item: ['label', 'icon', 'route' => ?string, 'active' => ?string route pattern]. --}}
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
    </a>
@else
    <span class="{{ $classes }} opacity-60" aria-disabled="true" title="Coming soon">
        <x-icon :name="$item['icon']" class="size-4" />
        {{ $item['label'] }}
    </span>
@endif
