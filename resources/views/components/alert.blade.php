{{-- Confirmation banner, for example after saving (ADR-4 tokens). --}}
<div role="status" {{ $attributes->class('flex items-center gap-2 rounded-lg bg-success-soft px-3 py-2 text-xs font-medium text-success') }}>
    <x-icon name="check-circle" class="size-4" />
    {{ $slot }}
</div>
