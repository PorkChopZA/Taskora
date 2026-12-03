<x-layouts.dashboard title="Boards · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading title="Boards" :subtitle="$client->name" icon="folder" />
    </x-slot:leading>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <div class="grid gap-4 lg:grid-cols-[1fr_320px] lg:items-start">
        <div class="flex flex-col gap-4">
            @if ($activeBoards->isEmpty())
                <x-card>
                    <div class="flex flex-col items-center gap-2 py-8 text-center">
                        @can('create', [App\Models\Board::class, $client])
                            <p class="text-sm font-medium text-ink">No boards yet</p>
                            <p class="text-xs">Create the first board for {{ $client->name }}.</p>
                        @else
                            <p class="text-sm font-medium text-ink">No boards to show</p>
                            <p class="text-xs">You only see the boards an administrator of {{ $client->name }} has given you access to.</p>
                        @endcan
                    </div>
                </x-card>
            @else
                {{-- Over the plan's limits, boards that aren't kept are read-only (ADR-34). --}}
                @php($planLimits = app(App\Billing\PlanLimits::class))
                <ul class="grid gap-4 sm:grid-cols-2">
                    @foreach ($activeBoards as $board)
                        <li>
                            <a href="{{ route('client.boards.show', ['board' => $board]) }}" class="group flex h-full flex-col gap-2 rounded-card border border-line p-3 transition-colors hover:bg-surface-muted">
                                <span class="flex items-center gap-2">
                                    <span class="flex size-8 shrink-0 items-center justify-center rounded-lg {{ $board->iconTileClasses() }}">
                                        <x-icon :name="$board->icon->value" class="size-4" />
                                    </span>
                                    <span class="min-w-0 grow truncate text-sm font-medium text-ink">{{ $board->name }}</span>
                                    @unless ($planLimits->isBoardKept($board))
                                        <x-chip tone="warning" data-not-kept>Not on your plan</x-chip>
                                    @endunless
                                    {{-- Cards still to finish: every active card that isn't in the board's Done swimlane (ADR-29). --}}
                                    @php($unfinished = $unfinishedCards[$board->id] ?? ['count' => 0, 'doneSwimlane' => null])
                                    @php($unfinishedLabel = $unfinished['count'].' '.($unfinished['count'] === 1 ? 'card' : 'cards').($unfinished['doneSwimlane'] !== null ? ' not in '.$unfinished['doneSwimlane'] : ' on the board'))
                                    <x-chip :tone="$unfinished['count'] > 0 ? 'primary' : 'neutral'" class="tabular-nums" title="{{ $unfinishedLabel }}" data-unfinished-count="{{ $unfinished['count'] }}">
                                        <span aria-hidden="true">{{ $unfinished['count'] }}</span>
                                        <span class="sr-only">{{ $unfinishedLabel }}</span>
                                    </x-chip>
                                    <x-icon name="chevron-right" class="size-4 transition-transform group-hover:translate-x-0.5" />
                                </span>
                                @if ($board->description)
                                    <span class="line-clamp-2 text-xs">{{ $board->description }}</span>
                                @endif
                                {{-- Activity on the board's cards, by day, over the last 30 days. --}}
                                @php($trend = $activityTrends[$board->id] ?? [])
                                @php($activityTotal = array_sum(array_column($trend, 'count')))
                                <span class="mt-auto flex flex-col gap-1" data-board-activity="{{ $activityTotal }}">
                                    <span class="flex items-baseline justify-between gap-2 text-xxs">
                                        <span class="text-ink-muted">Activity, last 30 days</span>
                                        <span class="font-medium text-ink tabular-nums">{{ $activityTotal }} {{ $activityTotal === 1 ? 'change' : 'changes' }}</span>
                                    </span>
                                    <x-sparkline :points="$trend" label="Changes" />
                                </span>
                                <span class="text-xxs text-ink-subtle">
                                    Created <x-time :at="$board->created_at" format="j M Y" />@if ($board->creator) by {{ $board->creator->name }}@endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($archivedBoards->isNotEmpty())
                <x-card title="Archived boards" icon="document-text">
                    <ul class="divide-y divide-line">
                        @foreach ($archivedBoards as $board)
                            <li class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                <a href="{{ route('client.boards.show', ['board' => $board]) }}" class="min-w-0 truncate text-sm text-ink hover:underline">{{ $board->name }}</a>
                                <span class="shrink-0 text-xxs">Archived <x-time :at="$board->archived_at" format="j M Y" /></span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>

        @can('create', [App\Models\Board::class, $client])
        <x-card title="New board" icon="plus">
            @if ($boardLimitMessage)
                <p class="text-xs" data-board-limit>{{ $boardLimitMessage }}</p>
                @can('manage-members', $client)
                    <x-button :href="route('client.plan.show')" size="sm" class="mt-3">See plans</x-button>
                @endcan
            @else
            <form method="POST" action="{{ route('client.boards.store') }}" class="flex flex-col gap-4">
                @csrf
                <x-form.field name="name" label="Name" maxlength="120" required />
                <x-form.textarea name="description" label="Description (optional)" maxlength="2000" />
                <x-button type="submit" variant="primary">Create board</x-button>
            </form>
            @endif
        </x-card>
        @endcan
    </div>
</x-layouts.dashboard>
