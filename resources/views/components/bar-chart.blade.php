{{--
    Single-series column chart, in the same look as the line chart (ADR-24): one hue, columns at most 24px wide
    with a rounded top and a square base on one baseline, the value on each cap, and recessive gridlines. $bars:
    list of ['label' => x-axis name, 'count' => int], in the order to show them. Names too long for their column
    are cut short; hovering a column shows its full name, and a hidden table gives screen readers every value.
    With many bars the chart scrolls sideways instead of squeezing them.
--}}
@props(['bars' => [], 'label' => 'Count', 'category' => 'Name'])

@php
    $largest = max(0, ...array_column($bars, 'count'));

    // The same "nice" y-axis as the line chart: about four steps of 1, 2 or 5 times a power of ten.
    $step = 1;
    if ($largest > 4) {
        $magnitude = 10 ** floor(log10($largest / 4));
        $step = (int) (collect([1, 2, 5, 10])->first(fn ($multiple) => $multiple * $magnitude >= $largest / 4) * $magnitude);
    }
    $top = max(4, (int) ceil($largest / $step) * $step);
    $ticks = range(0, $top, $step);

    $height = fn (int $count): float => round($count / $top * 100, 3);
@endphp

<div {{ $attributes->class('flex min-w-0 gap-2') }}>
    {{-- Y-axis ticks, offset by the space the value labels need above the plot. --}}
    <div class="relative mt-5 h-40 w-6 shrink-0 text-right text-xxs text-ink-subtle" aria-hidden="true">
        @foreach ($ticks as $tick)
            <span class="absolute right-0 translate-y-1/2 leading-none" style="bottom: {{ $height($tick) }}%">{{ $tick }}</span>
        @endforeach
    </div>

    <div class="min-w-0 grow overflow-x-auto">
        <div class="flex min-w-full flex-col" style="width: {{ count($bars) * 4 }}rem">
            <div class="relative mt-5 h-40">
                {{-- Gridlines --}}
                @foreach ($ticks as $tick)
                    <span class="absolute inset-x-0 h-px bg-line" style="bottom: {{ $height($tick) }}%" aria-hidden="true"></span>
                @endforeach

                <div class="absolute inset-0 flex" aria-hidden="true">
                    @foreach ($bars as $bar)
                        <div class="group relative flex h-full grow basis-0 justify-center" title="{{ $bar['label'] }}: {{ $bar['count'] }}" data-chart-bar>
                            <span class="absolute inset-0 rounded-lg group-hover:bg-surface-muted/60"></span>
                            <span class="relative mt-auto flex w-6 max-w-[60%] flex-col items-center" style="height: {{ $height($bar['count']) }}%">
                                <span class="absolute -top-1 -translate-y-full text-xxs font-semibold text-ink tabular-nums">{{ $bar['count'] }}</span>
                                <span class="size-full rounded-t bg-primary/85 group-hover:bg-primary"></span>
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- X-axis names --}}
            <div class="mt-1.5 flex text-xxs text-ink-subtle" aria-hidden="true">
                @foreach ($bars as $bar)
                    <span class="min-w-0 grow basis-0 truncate px-1 text-center">{{ $bar['label'] }}</span>
                @endforeach
            </div>
        </div>

        <table class="sr-only">
            <thead>
                <tr><th scope="col">{{ $category }}</th><th scope="col">{{ $label }}</th></tr>
            </thead>
            <tbody>
                @foreach ($bars as $bar)
                    <tr><th scope="row">{{ $bar['label'] }}</th><td>{{ $bar['count'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
