<x-layouts.dashboard title="Calendar · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading title="Calendar" :subtitle="$client->name" icon="calendar" />
    </x-slot:leading>

    {{-- Month navigation keeps the board filter; the filter keeps the month. --}}
    @php($boardQuery = $board ? ['board' => $board->id] : [])

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <x-button variant="icon" :href="route('client.calendar', ['month' => $previousMonth->format('Y-m')] + $boardQuery)" title="Previous month">
                <x-icon name="chevron-right" class="size-4 rotate-180" />
                <span class="sr-only">Previous month, {{ $previousMonth->format('F Y') }}</span>
            </x-button>
            <h2 class="min-w-36 text-center text-base font-semibold text-ink" data-calendar-month>{{ $month->format('F Y') }}</h2>
            <x-button variant="icon" :href="route('client.calendar', ['month' => $nextMonth->format('Y-m')] + $boardQuery)" title="Next month">
                <x-icon name="chevron-right" class="size-4" />
                <span class="sr-only">Next month, {{ $nextMonth->format('F Y') }}</span>
            </x-button>
            @unless ($month->isSameMonth($today))
                <x-button size="sm" :href="route('client.calendar', $boardQuery)">Today</x-button>
            @endunless
        </div>

        <form method="GET" action="{{ route('client.calendar') }}" class="flex items-center gap-2" data-auto-submit>
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <label for="calendar-board" class="text-xs font-medium text-ink">Board</label>
            <select id="calendar-board" name="board" class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                <option value="">All boards</option>
                @foreach ($boards as $option)
                    <option value="{{ $option->id }}" @selected($board?->is($option))>{{ $option->name }}</option>
                @endforeach
            </select>
            <x-button type="submit" size="sm" data-auto-submit-button>Show</x-button>
        </form>
    </div>

    {{-- Medium screens and up: a month grid, Monday to Sunday. --}}
    <div class="hidden overflow-hidden rounded-card border border-line md:block">
        <table class="w-full table-fixed border-collapse" aria-label="{{ $month->format('F Y') }}">
            <thead class="bg-surface-muted">
                <tr>
                    @foreach ($weeks->first() as $day)
                        <th scope="col" class="border-b border-line px-2 py-1.5 text-start text-xxs font-medium uppercase tracking-wide">
                            <abbr title="{{ $day->format('l') }}" class="no-underline">{{ $day->format('D') }}</abbr>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($weeks as $week)
                    <tr>
                        @foreach ($week as $day)
                            @php($dayCards = $cardsByDay->get($day->toDateString(), collect()))
                            <td
                                @class([
                                    'h-28 border-line align-top [&:not(:last-child)]:border-r',
                                    'border-b' => ! $loop->parent->last,
                                    'bg-surface-muted/50' => ! $day->isSameMonth($month),
                                ])
                                data-calendar-day="{{ $day->toDateString() }}"
                                @if ($day->isSameDay($today)) aria-current="date" @endif
                            >
                                <div class="flex flex-col gap-1 p-1.5">
                                    <span @class([
                                        'flex size-6 items-center justify-center rounded-full text-xs',
                                        'bg-primary font-semibold text-white' => $day->isSameDay($today),
                                        'text-ink' => ! $day->isSameDay($today) && $day->isSameMonth($month),
                                        'text-ink-subtle' => ! $day->isSameDay($today) && ! $day->isSameMonth($month),
                                    ])>
                                        {{ $day->day }}<span class="sr-only"> {{ $day->format('F') }}@if ($day->isSameDay($today)) (today)@endif</span>
                                    </span>
                                    @foreach ($dayCards as $card)
                                        @include('client.calendar-card', ['card' => $card])
                                    @endforeach
                                </div>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Small screens: only the days in this month that have cards. --}}
    @php($daysWithCards = $cardsByDay->filter(fn ($cards, $date) => str_starts_with($date, $month->format('Y-m'))))
    <div class="md:hidden">
        @if ($daysWithCards->isEmpty())
            <p class="text-sm">Nothing assigned to you is due in {{ $month->format('F') }}.</p>
        @else
            <ol class="flex flex-col gap-3">
                @foreach ($daysWithCards as $date => $dayCards)
                    @php($day = \Carbon\CarbonImmutable::parse($date))
                    <li class="rounded-card border border-line p-3">
                        <p class="mb-2 text-xs font-medium text-ink">{{ $day->format('l j F') }}@if ($day->isSameDay($today)) · Today @endif</p>
                        <div class="flex flex-col gap-1">
                            @foreach ($dayCards as $card)
                                @include('client.calendar-card', ['card' => $card])
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>

    @if ($cardsByDay->isEmpty() && $undatedCards->isEmpty())
        <p class="mt-4 text-xs">Cards assigned to you{{ $board ? ' on '.$board->name : '' }} with a due date in {{ $month->format('F') }} appear here.</p>
    @endif

    @if ($undatedCards->isNotEmpty())
        <x-card :title="'No due date ('.$undatedCards->count().')'" icon="clipboard-document-check" class="mt-4 max-w-xl" data-calendar-undated>
            <ul class="divide-y divide-line">
                @foreach ($undatedCards as $card)
                    <x-card-list-item :card="$card" />
                @endforeach
            </ul>
        </x-card>
    @endif
</x-layouts.dashboard>
