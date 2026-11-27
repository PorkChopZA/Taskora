{{-- Circular progress ring with the percentage in the middle. $value: 0–100. --}}
@props(['value', 'label' => null])

@php
    $value = max(0, min(100, (int) $value));
    $circumference = 2 * M_PI * 42;
@endphp

<div
    role="img"
    aria-label="{{ $label ?? $value.'%' }}"
    {{ $attributes->class('relative size-24 shrink-0') }}
>
    <svg viewBox="0 0 100 100" class="size-full -rotate-90" aria-hidden="true">
        <circle cx="50" cy="50" r="42" fill="none" stroke-width="8" class="stroke-surface-muted" />
        <circle
            cx="50" cy="50" r="42" fill="none" stroke-width="8" stroke-linecap="round"
            class="stroke-primary"
            stroke-dasharray="{{ round($circumference, 2) }}"
            stroke-dashoffset="{{ round($circumference * (1 - $value / 100), 2) }}"
        />
    </svg>
    <span class="absolute inset-0 flex items-center justify-center text-lg font-semibold text-ink" aria-hidden="true">{{ $value }}%</span>
</div>
