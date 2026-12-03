{{-- One client report (ADR-32): filters, the cards as a table, and a CSV download of the same rows. --}}
@php
    $isCompleted = $report === App\Enums\Report::Completed;
    $selectClasses = 'h-9 rounded-lg border border-line bg-white px-2 text-xs text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20';
@endphp

<x-layouts.dashboard title="{{ $report->label() }} · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading :title="$report->label()" :subtitle="$client->name" :icon="$report->icon()" />
    </x-slot:leading>

    <x-card>
        @if (count($reports) > 1)
            <nav class="flex flex-wrap gap-1 rounded-lg bg-surface-muted p-1 text-xs font-medium" aria-label="Reports">
                @foreach ($reports as $option)
                    <a
                        href="{{ route('client.reports.show', $option) }}"
                        @class([
                            'grow rounded-lg border px-2 py-1.5 text-center transition-colors duration-200',
                            'border-line bg-white text-ink' => $option === $report,
                            'border-transparent hover:text-ink' => $option !== $report,
                        ])
                        @if ($option === $report) aria-current="page" @endif
                    >{{ $option->label() }}</a>
                @endforeach
            </nav>
        @endif

        <div class="mt-3 flex flex-wrap items-end justify-between gap-2">
            <form method="GET" action="{{ route('client.reports.show', $report) }}" class="flex flex-wrap items-end gap-2" data-report-filters>
                <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                    Board
                    <select name="board" class="{{ $selectClasses }}">
                        <option value="">All boards</option>
                        @foreach ($cardReport->boards as $option)
                            <option value="{{ $option->id }}" @selected($cardReport->board?->is($option))>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </label>

                @if ($isCompleted)
                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                        Completed from
                        <input type="date" name="from" value="{{ $cardReport->from->toDateString() }}" class="{{ $selectClasses }}">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                        to
                        <input type="date" name="to" value="{{ $cardReport->to->toDateString() }}" class="{{ $selectClasses }}">
                    </label>
                @elseif ($cardReport->board)
                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                        Swimlane
                        <select name="swimlane" class="{{ $selectClasses }}">
                            <option value="">All swimlanes</option>
                            @foreach ($cardReport->swimlanes as $option)
                                <option value="{{ $option->id }}" @selected($cardReport->swimlane?->is($option))>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif

                <x-button type="submit" size="sm" class="h-9">Filter</x-button>
            </form>

            <x-button :href="route('client.reports.download', ['report' => $report, ...$cardReport->parameters()])" size="sm" class="h-9">
                <x-icon name="document-text" class="size-4" />
                Download CSV
            </x-button>
        </div>

        <p class="mt-3 text-xs">
            {{ $cards->total() }} {{ Str::plural('card', $cards->total()) }}
            @if ($isCompleted)
                completed from {{ $cardReport->from->format('j M Y') }} to {{ $cardReport->to->format('j M Y') }}.
            @else
                open.
            @endif
            Times are in your time zone ({{ auth()->user()->timezone }}).
        </p>

        @if ($cards->isEmpty())
            <div class="flex flex-col items-center gap-2 py-10 text-center">
                <p class="text-sm font-medium text-ink">No cards here</p>
                <p class="text-xs">
                    @if ($cardReport->boards->isEmpty())
                        You don't have access to any boards yet.
                    @elseif ($isCompleted)
                        Cards show here when they are moved to their board's Done swimlane. Try a longer date range.
                    @else
                        Every card is done.
                    @endif
                </p>
            </div>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[880px] text-left text-sm" data-report-table>
                    <thead class="bg-surface-muted text-xs font-medium">
                        <tr>
                            <th scope="col" class="rounded-s-lg px-3 py-2">Card</th>
                            <th scope="col" class="px-3 py-2">Assigned to</th>
                            <th scope="col" class="px-3 py-2">Created</th>
                            @if ($isCompleted)
                                <th scope="col" class="px-3 py-2">Completed</th>
                            @else
                                <th scope="col" class="px-3 py-2">Swimlane</th>
                                <th scope="col" class="px-3 py-2">In swimlane since</th>
                            @endif
                            <th scope="col" class="rounded-e-lg px-3 py-2" title="From created to {{ $isCompleted ? 'completed' : 'entering its current swimlane' }}">Open for</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($cards as $card)
                            <tr class="transition-colors duration-150 hover:bg-surface-muted">
                                <td class="px-3 py-3">
                                    <a href="{{ route('client.boards.cards.show', ['board' => $card->board, 'card' => $card]) }}" class="font-medium text-ink hover:underline">
                                        <span class="text-xs text-ink-subtle">#{{ $card->number }}</span> {{ $card->title }}
                                    </a>
                                    <p class="text-xs">
                                        {{ $card->board->name }}
                                        @if ($card->isArchived())
                                            · archived
                                        @endif
                                    </p>
                                </td>
                                <td class="px-3 py-3 text-xs">{{ App\Support\CardReport::assigneeNames($card) }}</td>
                                <td class="px-3 py-3 text-xs whitespace-nowrap"><x-time :at="$card->created_at" /></td>
                                @unless ($isCompleted)
                                    <td class="px-3 py-3 text-xs">{{ $card->swimlane->name }}</td>
                                @endunless
                                <td class="px-3 py-3 text-xs whitespace-nowrap"><x-time :at="App\Support\CardReport::enteredAt($card)" /></td>
                                <td class="px-3 py-3 text-xs whitespace-nowrap">{{ App\Support\CardReport::duration(App\Support\CardReport::secondsOpen($card)) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $cards->links() }}</div>
        @endif
    </x-card>
</x-layouts.dashboard>
