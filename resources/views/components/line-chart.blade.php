{{--
    Single-series line chart with a soft filled area (ADR-24). $points: list of ['label' => tooltip label,
    'axisLabel' => x-axis label or null, 'count' => int]. The line is an SVG stretched to the plot; axis labels,
    the hover dot and tooltips are HTML, so text stays crisp at any width. Hovering or focusing a column shows
    its exact count without JavaScript. A hidden table gives screen readers every value.
--}}
@props(['points' => [], 'label' => 'Count'])

@php
    $pointCount = max(1, count($points));
    $largest = max(0, ...array_column($points, 'count'));

    // A "nice" y-axis: about four steps of 1, 2 or 5 times a power of ten, topping out at or above the largest value.
    $step = 1;
    if ($largest > 4) {
        $magnitude = 10 ** floor(log10($largest / 4));
        $step = (int) (collect([1, 2, 5, 10])->first(fn ($multiple) => $multiple * $magnitude >= $largest / 4) * $magnitude);
    }
    $top = max(4, (int) ceil($largest / $step) * $step);
    $ticks = range(0, $top, $step);

    $x = fn (int $index): float => round(($index + 0.5) / $pointCount * 100, 3);
    $y = fn (int $count): float => round(100 - $count / $top * 100, 3);

    $line = collect($points)->values()->map(fn ($point, $index) => ($index === 0 ? 'M' : 'L').$x($index).' '.$y($point['count']))->implode(' ');
    $area = $points === [] ? '' : $line.' L'.$x($pointCount - 1).' 100 L'.$x(0).' 100 Z';
@endphp

<div {{ $attributes->class('flex min-w-0 gap-2') }}>
    {{-- Y-axis ticks --}}
    <div class="relative h-40 w-6 shrink-0 text-right text-xxs text-ink-subtle" aria-hidden="true">
        @foreach ($ticks as $tick)
            <span class="absolute right-0 -translate-y-1/2 leading-none" style="top: {{ $y($tick) }}%">{{ $tick }}</span>
        @endforeach
    </div>

    <div class="min-w-0 grow">
        <div class="relative h-40">
            <svg class="absolute inset-0 size-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                @foreach ($ticks as $tick)
                    <line x1="0" x2="100" y1="{{ $y($tick) }}" y2="{{ $y($tick) }}" class="stroke-line" stroke-width="1" vector-effect="non-scaling-stroke" />
                @endforeach
                @if ($points !== [])
                    <path d="{{ $area }}" class="fill-primary/10" />
                    <path d="{{ $line }}" fill="none" class="stroke-primary" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                @endif
            </svg>

            {{-- Hover columns: a hairline, a dot on the line and the count, per point. --}}
            <div class="absolute inset-0 flex" aria-hidden="true">
                @foreach ($points as $index => $point)
                    <div class="group relative h-full grow basis-0" data-chart-point>
                        <span class="absolute inset-y-0 left-1/2 hidden w-px -translate-x-1/2 bg-ink-subtle/60 group-hover:block"></span>
                        <span class="absolute left-1/2 hidden size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-primary ring-2 ring-white group-hover:block" style="top: {{ $y($point['count']) }}%"></span>
                        <span @class([
                            'pointer-events-none absolute -top-2 z-10 hidden -translate-y-full whitespace-nowrap rounded-lg border border-line bg-white px-2 py-1 shadow-sm group-hover:block',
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
        </div>

        {{-- X-axis labels --}}
        <div class="relative mt-1.5 h-4 text-xxs text-ink-subtle" aria-hidden="true">
            @foreach ($points as $index => $point)
                @if ($point['axisLabel'] !== null)
                    <span class="absolute -translate-x-1/2 whitespace-nowrap" style="left: {{ $x($index) }}%">{{ $point['axisLabel'] }}</span>
                @endif
            @endforeach
        </div>

        <table class="sr-only">
            <thead>
                <tr><th scope="col">Time</th><th scope="col">{{ $label }}</th></tr>
            </thead>
            <tbody>
                @foreach ($points as $point)
                    <tr><th scope="row">{{ $point['label'] }}</th><td>{{ $point['count'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
