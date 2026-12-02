<x-layouts.dashboard :title="$client->name">
    <x-slot:leading>
        <x-avatar :name="auth()->user()->name" size="lg" />
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-ink">{{ auth()->user()->name }}</p>
            <p class="truncate text-xs font-medium text-ink-muted">Welcome back to {{ $client->name }}</p>
        </div>
    </x-slot:leading>

    <x-slot:actions>
        <x-button :href="route('client.boards.index')">
            <x-icon name="folder" class="size-4" />
            All boards
        </x-button>
        <x-button variant="primary" :href="route('client.boards.index')">
            <x-icon name="plus" class="size-4" />
            New board
        </x-button>
    </x-slot:actions>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    @if ($boards->isEmpty())
        <x-card class="mb-4 max-w-xl">
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                @can('create', [App\Models\Board::class, $client])
                    <p class="text-sm font-medium text-ink">Start with a board</p>
                    <p class="text-xs">Boards hold swimlanes such as To do, Doing and Done, with cards you move between them.</p>
                    <x-button variant="primary" :href="route('client.boards.index')">
                        <x-icon name="plus" class="size-4" />
                        Create a board
                    </x-button>
                @else
                    <p class="text-sm font-medium text-ink">No boards to show yet</p>
                    <p class="text-xs">You'll see a board here once an administrator of {{ $client->name }} gives you access to it.</p>
                @endcan
            </div>
        </x-card>
    @else
        @include('client.incoming-cards', $incomingCards)
    @endif

    <div class="columns-1 gap-4 sm:columns-2 lg:columns-3">
        {{-- Needs attention --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="Needs attention" icon="clock">
                @php($attention = ['Assigned to me' => $assignedToMe, 'Overdue' => $overdue, 'Due this week' => $dueSoon, 'Added by me' => $addedByMe])

                <x-tabs id="attention" :tabs="array_keys($attention)" label="Cards that need attention" />

                @foreach (array_values($attention) as $index => $cards)
                    <x-tab-panel id="attention" :index="$index" class="pt-3">
                        @if ($cards->isEmpty())
                            <p class="py-2 text-xs">
                                {{ match ($index) { 0 => 'Nothing is assigned to you.', 1 => 'Nothing is overdue.', 2 => 'Nothing is due in the next 7 days.', default => "You haven't added any cards yet." } }}
                            </p>
                        @else
                            <ul class="divide-y divide-line">
                                @foreach ($cards as $card)
                                    <x-card-list-item :card="$card">
                                        @if ($card->due_on)
                                            <x-chip :tone="$card->isOverdue($today) ? 'danger' : 'warning'">
                                                <x-icon name="calendar" class="size-3.5" />
                                                {{ $card->due_on->format('j M') }}
                                            </x-chip>
                                        @endif
                                    </x-card-list-item>
                                @endforeach
                            </ul>
                        @endif
                    </x-tab-panel>
                @endforeach
            </x-card>
        </div>

        {{-- At a glance --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="At a glance" icon="chart-bar">
                <div class="flex justify-between gap-4">
                    <div class="space-y-3">
                        <div>
                            <p class="text-sm font-medium text-ink">{{ $totals['cards'] }} {{ Str::plural('card', $totals['cards']) }}</p>
                            <p class="text-xs">On {{ $boards->count() }} {{ Str::plural('board', $boards->count()) }}</p>
                        </div>
                        <div>
                            <p @class(['text-sm font-medium', 'text-danger' => $totals['overdue'] > 0, 'text-ink' => $totals['overdue'] === 0])>{{ $totals['overdue'] }} overdue</p>
                            <p class="text-xs">Due before today</p>
                        </div>
                    </div>

                    @php($chartBoards = $boards->sortByDesc('cards_count')->take(7)->values())
                    @php($mostCards = max(1, (int) $chartBoards->max('cards_count')))
                    @if ($chartBoards->isNotEmpty())
                        <div class="flex h-20 items-end gap-1.5" role="img" aria-label="Cards per board: {{ $chartBoards->map(fn ($board) => $board->name.' '.$board->cards_count)->implode(', ') }}">
                            @foreach ($chartBoards as $board)
                                <div
                                    @class(['w-3 rounded-sm', 'bg-primary' => $loop->even, 'bg-primary/60' => $loop->odd])
                                    style="height: {{ max(4, round($board->cards_count / $mostCards * 100)) }}%"
                                    title="{{ $board->name }}: {{ $board->cards_count }}"
                                ></div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </x-card>
        </div>

        {{-- Recently moved --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="Recently moved" icon="arrow-path">
                @if ($recentlyMoved->isEmpty())
                    <p class="text-xs">No moves yet. When cards move between swimlanes, they show here.</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($recentlyMoved as $move)
                            <li class="py-2.5 first:pt-0 last:pb-0">
                                <a href="{{ route('client.boards.cards.show', ['board' => $move->card->board, 'card' => $move->card]) }}" data-card-id="{{ $move->card->number }}" class="group block min-w-0">
                                    <span class="block truncate text-sm text-ink group-hover:underline">{{ $move->card->title }}</span>
                                    <span class="block truncate text-xs">{{ $move->data['from'] ?? '?' }} → {{ $move->data['to'] ?? '?' }} · {{ $move->card->board->name }}</span>
                                </a>
                                <span class="text-xxs">{{ $move->user?->name ?? 'Someone' }} · <x-time :at="$move->created_at" relative /></span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        {{-- Boards --}}
        @if ($boards->isNotEmpty())
            <div class="mb-4 break-inside-avoid">
                <x-card title="Boards" icon="folder">
                    <x-slot:action>
                        <x-button size="sm" :href="route('client.boards.index')">See all</x-button>
                    </x-slot:action>

                    <ul class="divide-y divide-line">
                        @foreach ($boards as $board)
                            <li class="py-2.5 first:pt-0 last:pb-0">
                                <a href="{{ route('client.boards.show', ['board' => $board]) }}" class="group flex items-center justify-between gap-2">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg {{ $board->iconTileClasses() }}">
                                            <x-icon :name="$board->icon->value" class="size-4" />
                                        </span>
                                        <span class="truncate text-sm text-ink group-hover:underline">{{ $board->name }}</span>
                                    </span>
                                    <x-chip>{{ $board->cards_count }} {{ Str::plural('card', $board->cards_count) }}</x-chip>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            </div>
        @endif

        {{-- Team --}}
        <div class="mb-4 break-inside-avoid">
            <x-card title="Team" icon="user-group">
                @can('manage-members', $client)
                    <x-slot:action>
                        <x-button size="sm" :href="route('client.members.index')">Manage</x-button>
                    </x-slot:action>
                @endcan

                <div class="space-y-3">
                    <div class="flex items-center gap-1">
                        <div class="flex ps-0.5">
                            @foreach ($memberships->take(5) as $membership)
                                <x-avatar :name="$membership->user->name" size="xs" stacked class="-ms-0.5" />
                            @endforeach
                        </div>
                        <p class="text-xxs">{{ $memberships->count() }} {{ Str::plural('person', $memberships->count()) }}@if ($openInvitations > 0) · {{ $openInvitations }} invited @endif</p>
                    </div>

                    @if ($memberships->isEmpty())
                        <p class="text-xs">No one has joined yet. Invited people appear here once they accept.</p>
                    @endif

                    <ul class="divide-y divide-line">
                        @foreach ($memberships as $membership)
                            <li class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                <span class="flex min-w-0 items-center gap-2">
                                    <x-avatar :name="$membership->user->name" />
                                    <span class="truncate text-sm text-ink">{{ $membership->user->name }}</span>
                                </span>
                                @if ($membership->role === App\Enums\Role::Admin)
                                    <x-chip tone="primary">Administrator</x-chip>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </x-card>
        </div>
    </div>
</x-layouts.dashboard>
