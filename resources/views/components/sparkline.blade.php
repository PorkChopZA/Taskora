{{--
    A small trend line without axes, for lists such as the Boards page. $points: list of ['label' => tooltip
    label, 'count' => int], oldest first. Same look as the Overview's line chart (ADR-24): a primary line over a
    soft area, with the latest value marked. Hovering a day shows its count; a hidden table gives screen readers
    every value, and $label names what is counted.
--}}
@props(['points' => [], 'label' => 'Count'])

@php
    $pointCount = max(1, count($points));
    $top = max(1, ...array_column($points, 'count'));

    // 2% headroom top and bottom, so the 2px line isn't clipped at the extremes.
    $x = fn (int $index): float => $pointCount === 1 ? 50 : round($index / ($pointCount - 1) * 100, 3);
    $y = fn (int $count): float => round(96 - $count / $top * 92, 3);

    $line = collect($points)->values()->map(fn ($point, $index) => ($index === 0 ? 'M' : 'L').$x($index).' '.$y($point['count']))->implode(' ');
    $area = $points === [] ? '' : $line.' L'.$x($pointCount - 1).' 100 L'.$x(0).' 100 Z';
    $last = $points === [] ? null : $points[$pointCount - 1];
@endphp

<div {{ $attributes->class('relative h-8 min-w-0') }}>
    <svg class="absolute inset-0 size-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
        <line x1="0" x2="100" y1="100" y2="100" class="stroke-line" stroke-width="1" vector-effect="non-scaling-stroke" />
        @if ($points !== [])
            <path d="{{ $area }}" class="fill-primary/10" />
            <path d="{{ $line }}" fill="none" class="stroke-primary" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
        @endif
    </svg>

    @if ($last !== null)
        {{-- The latest value, as a dot with a white ring so it stands off the line. --}}
        <span class="pointer-events-none absolute size-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-primary ring-2 ring-white" style="left: {{ $x($pointCount - 1) }}%; top: {{ $y($last['count']) }}%" aria-hidden="true"></span>
    @endif

    {{-- Hover columns, wider than the line: a hairline, a dot and the day's count. A named group (group/point), so a
         surrounding "group" such as a board tile link doesn't open every tooltip at once. --}}
    <div class="absolute inset-0 flex" aria-hidden="true">
        @foreach ($points as $index => $point)
            <div class="group/point relative h-full grow basis-0" data-sparkline-point>
                <span class="absolute inset-y-0 left-1/2 hidden w-px -translate-x-1/2 bg-ink-subtle/60 group-hover/point:block"></span>
                <span class="absolute left-1/2 hidden size-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-primary ring-2 ring-white group-hover/point:block" style="top: {{ $y($point['count']) }}%"></span>
                <span @class([
                    'pointer-events-none absolute -top-2 z-10 hidden -translate-y-full whitespace-nowrap rounded-lg border border-line bg-white px-2 py-1 shadow-sm group-hover/point:block',
                    'left-0' => $index < $pointCount / 4,
                    'right-0' => $index >= $pointCount * 3 / 4,
                    'left-1/2 -translate-x-1/2' => $index >= $pointCount / 4 && $index < $pointCount * 3 / 4,
                ])>
                    <span class="block text-sm font-semibold text-ink">{{ $point['count'] }}</span>
                    <span class="block text-xxs text-ink-muted">{{ $point['label'] }}</span>
                </span>
            </div>
        @endforeach
    </div>

    <table class="sr-only">
        <thead>
            <tr><th scope="col">Day</th><th scope="col">{{ $label }}</th></tr>
        </thead>
        <tbody>
            @foreach ($points as $point)
                <tr><th scope="row">{{ $point['label'] }}</th><td>{{ $point['count'] }}</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
