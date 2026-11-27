{{--
    Small pill label for statuses and counters.
    Tones: "neutral" (no fill), "primary", "success", "warning" and "danger".
--}}
@props(['tone' => 'neutral'])

<span {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-1 rounded-full px-1.5 py-0.5 text-xxs font-medium whitespace-nowrap',
    match ($tone) {
        'primary' => 'bg-primary/10 text-primary',
        'success' => 'bg-success-soft text-success',
        'warning' => 'bg-warning-soft text-warning',
        'danger' => 'bg-danger-soft text-danger',
        default => 'text-ink-muted',
    },
]) }}>
    {{ $slot }}
</span>
