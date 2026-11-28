<x-layouts.dashboard title="{{ $openCard ? $openCard->title.' · ' : '' }}{{ $board->name }} · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading :title="$board->name" :subtitle="$client->name" icon="folder" />
    </x-slot:leading>

    <x-slot:actions>
        <x-button :href="route('client.boards.index')">All boards</x-button>
        @if ($archivedCards->isNotEmpty() || ($archivedSearch ?? '') !== '')
            <x-button :href="route('client.boards.show', ['board' => $board, 'archived' => 1])" data-archived-cards-open aria-haspopup="dialog">Archived cards</x-button>
        @endif
        @can('update', $board)
            <x-button :href="route('client.boards.edit', ['board' => $board])">Settings</x-button>
        @endcan
        @if (! $board->isArchived())
            @can('archive', $board)
                <form method="POST" action="{{ route('client.boards.archive', ['board' => $board]) }}">
                    @csrf
                    <x-button type="submit" class="text-danger">Archive</x-button>
                </form>
            @endcan
        @endif
    </x-slot:actions>

    @php($canEdit = Gate::allows('updateContents', $board))
    @php($canManage = Gate::allows('manageStructure', $board))
    @php($today = auth()->user()->localToday())

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    @if ($errors->any() && ! $openCard)
        <p role="alert" class="mb-4 flex items-center gap-2 rounded-lg bg-danger-soft px-3 py-2 text-xs font-medium text-danger">
            <x-icon name="exclamation-triangle" class="size-4" />
            {{ $errors->first() }}
        </p>
    @endif

    @if ($board->isArchived())
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-warning-soft px-3 py-2 text-xs text-ink">
            <span class="flex items-center gap-2">
                <x-icon name="exclamation-triangle" class="size-4 text-warning" />
                This board was archived on <x-time :at="$board->archived_at" format="j M Y" />. It's read-only until it's restored.
            </span>
            @can('restore', $board)
                <form method="POST" action="{{ route('client.boards.restore', ['board' => $board]) }}">
                    @csrf
                    @method('DELETE')
                    <x-button type="submit" size="sm">Restore board</x-button>
                </form>
            @endcan
        </div>
    @endif

    @if ($board->description)
        <p class="mb-4 max-w-3xl text-sm">{{ $board->description }}</p>
    @endif

    {{-- Drag and drop messages (ADR-8): successes are announced to screen readers, failures are shown. --}}
    <p data-board-status role="status" class="sr-only"></p>
    <p data-board-error role="alert" hidden class="mb-4 flex items-center gap-2 rounded-lg bg-danger-soft px-3 py-2 text-xs font-medium text-danger">
        <x-icon name="exclamation-triangle" class="size-4" />
        <span data-board-error-text></span>
    </p>

    {{-- The board: swimlanes left to right, cards top to bottom. Scrolls sideways when it's wider than the page.
         Members can drag cards between swimlanes; board administrators can also drag swimlanes by their name
         (ADR-17). The Move to menu and the swimlane menu do the same without a mouse. --}}
    <div class="-mx-4 overflow-x-auto px-4 pb-4 md:-mx-6 md:px-6">
        <ol class="flex items-start gap-4" aria-label="Swimlanes" data-board data-board-id="{{ $board->id }}" @if ($canEdit) data-board-editable @endif>
            @foreach ($swimlanes as $swimlane)
                <li
                    class="group/lane flex w-72 shrink-0 flex-col rounded-card border border-line bg-surface-muted/60 data-collapsed:w-12"
                    data-swimlane="{{ $swimlane->id }}"
                    data-move-url="{{ route('client.boards.swimlanes.move', ['board' => $board, 'swimlane' => $swimlane]) }}"
                >
                    {{-- Double-click the header, or use the toggle, to collapse the swimlane to a narrow strip. Each viewer's
                         choice is remembered in their browser (resources/js/app.js). --}}
                    <div class="flex items-center gap-2 px-3 pt-3 pb-2 group-data-collapsed/lane:flex-col group-data-collapsed/lane:px-0 group-data-collapsed/lane:py-3" data-swimlane-header>
                        <button
                            type="button"
                            class="sr-only flex size-5 shrink-0 items-center justify-center rounded-full hover:bg-white focus:not-sr-only group-data-collapsed/lane:not-sr-only"
                            aria-expanded="true"
                            data-swimlane-toggle
                            data-collapse-label="Collapse {{ $swimlane->name }}"
                            data-expand-label="Expand {{ $swimlane->name }}"
                            title="Collapse {{ $swimlane->name }}"
                        >
                            <span class="size-3 rounded-full bg-ink-subtle/50" aria-hidden="true"></span>
                            <span class="sr-only" data-swimlane-toggle-label>Collapse {{ $swimlane->name }}</span>
                        </button>
                        <h2
                            @class(['min-w-0 grow truncate text-sm font-medium text-ink select-none group-data-collapsed/lane:grow-0 group-data-collapsed/lane:[writing-mode:vertical-rl]', 'cursor-grab active:cursor-grabbing' => $canManage])
                            @if ($canManage) data-swimlane-handle title="Drag to move {{ $swimlane->name }}" @endif
                            data-swimlane-name
                        >{{ $swimlane->name }}</h2>
                        <span class="rounded-full bg-white px-1.5 text-xxs font-medium" title="{{ $swimlane->cards->count() }} cards" data-card-count>{{ $swimlane->cards->count() }}</span>

                        @if ($canManage)
                            <details class="relative group-data-collapsed/lane:hidden">
                                <summary class="flex size-7 cursor-pointer list-none items-center justify-center rounded-lg hover:bg-white [&::-webkit-details-marker]:hidden">
                                    <x-icon name="ellipsis-vertical" class="size-4" />
                                    <span class="sr-only">Options for {{ $swimlane->name }}</span>
                                </summary>
                                <div class="absolute right-0 z-10 mt-1 flex w-56 flex-col gap-3 rounded-lg border border-line bg-white p-3 shadow-lg">
                                    <form method="POST" action="{{ route('client.boards.swimlanes.update', ['board' => $board, 'swimlane' => $swimlane]) }}" class="flex flex-col gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <label for="rename-{{ $swimlane->id }}" class="text-xs font-medium text-ink">Rename</label>
                                        <input id="rename-{{ $swimlane->id }}" name="name" value="{{ $swimlane->name }}" maxlength="80" required class="h-9 rounded-lg border border-line px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                        <x-button type="submit" size="sm">Save</x-button>
                                    </form>

                                    <div class="flex gap-2">
                                        @unless ($loop->first)
                                            <form method="POST" action="{{ route('client.boards.swimlanes.move', ['board' => $board, 'swimlane' => $swimlane]) }}" class="grow">
                                                @csrf
                                                @method('PATCH')
                                                @if ($loop->index > 1)
                                                    <input type="hidden" name="previous_swimlane_id" value="{{ $swimlanes[$loop->index - 2]->id }}">
                                                @endif
                                                <input type="hidden" name="next_swimlane_id" value="{{ $swimlanes[$loop->index - 1]->id }}">
                                                <x-button type="submit" size="sm" class="w-full">Move left</x-button>
                                            </form>
                                        @endunless
                                        @unless ($loop->last)
                                            <form method="POST" action="{{ route('client.boards.swimlanes.move', ['board' => $board, 'swimlane' => $swimlane]) }}" class="grow">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="previous_swimlane_id" value="{{ $swimlanes[$loop->index + 1]->id }}">
                                                @if ($loop->remaining > 1)
                                                    <input type="hidden" name="next_swimlane_id" value="{{ $swimlanes[$loop->index + 2]->id }}">
                                                @endif
                                                <x-button type="submit" size="sm" class="w-full">Move right</x-button>
                                            </form>
                                        @endunless
                                    </div>

                                    <form method="POST" action="{{ route('client.boards.swimlanes.archive', ['board' => $board, 'swimlane' => $swimlane]) }}">
                                        @csrf
                                        <x-button type="submit" size="sm" class="w-full text-danger">Archive swimlane</x-button>
                                    </form>
                                </div>
                            </details>
                        @endif
                    </div>

                    <ol class="flex min-h-10 flex-col gap-2 px-3 group-data-collapsed/lane:hidden" aria-label="Cards in {{ $swimlane->name }}" data-cards="{{ $swimlane->id }}">
                        @foreach ($swimlane->cards as $card)
                            <li data-card="{{ $card->id }}" @if ($canEdit) data-move-url="{{ route('client.boards.cards.move', ['board' => $board, 'card' => $card]) }}" @endif>
                                <a
                                    href="{{ route('client.boards.cards.show', ['board' => $board, 'card' => $card]) }}"
                                    data-card-id="{{ $card->id }}"
                                    @class([
                                        'block rounded-lg border bg-white p-2.5 text-sm text-ink shadow-xs transition-colors hover:border-primary/40',
                                        'border-primary ring-2 ring-primary/20' => $openCard?->is($card),
                                        'border-line' => ! $openCard?->is($card),
                                    ])
                                >
                                    @if ($card->labels->isNotEmpty())
                                        <span class="mb-1.5 flex flex-wrap gap-1">
                                            @foreach ($card->labels as $label)
                                                <span class="rounded-full px-1.5 py-0.5 text-xxs font-medium {{ $label->colour->chipClasses() }}">{{ $label->name }}</span>
                                            @endforeach
                                        </span>
                                    @endif
                                    <span class="block break-words" data-card-title>{{ $card->title }}</span>
                                    @if ($card->due_on || $card->description || $card->assignees->isNotEmpty() || $card->checklist_items_count > 0)
                                        <span class="mt-2 flex items-center gap-2">
                                            @if ($card->due_on)
                                                <x-chip :tone="$card->isOverdue($today) ? 'danger' : 'neutral'" class="px-0">
                                                    <x-icon name="calendar" class="size-3.5" />
                                                    {{ $card->due_on->format('j M') }}
                                                    @if ($card->isOverdue($today))<span class="sr-only">(overdue)</span>@endif
                                                </x-chip>
                                            @endif
                                            @if ($card->description)
                                                <x-icon name="document-text" class="size-3.5 text-ink-subtle" title="Has a description" />
                                            @endif
                                            @if ($card->checklist_items_count > 0)
                                                <x-chip :tone="$card->completed_checklist_items_count === $card->checklist_items_count ? 'success' : 'neutral'" class="px-0" title="Checklist: {{ $card->completed_checklist_items_count }} of {{ $card->checklist_items_count }} done">
                                                    <x-icon name="check-circle" class="size-3.5" />
                                                    {{ $card->completed_checklist_items_count }}/{{ $card->checklist_items_count }}
                                                </x-chip>
                                            @endif
                                            @if ($card->assignees->isNotEmpty())
                                                <span class="ms-auto flex ps-0.5" title="Assigned to {{ $card->assignees->pluck('name')->join(', ', ' and ') }}">
                                                    @foreach ($card->assignees->take(3) as $assignee)
                                                        <x-avatar :name="$assignee->name" size="xs" stacked class="-ms-0.5" />
                                                    @endforeach
                                                </span>
                                            @endif
                                        </span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ol>

                    @if ($canEdit)
                        <form method="POST" action="{{ route('client.boards.swimlanes.cards.store', ['board' => $board, 'swimlane' => $swimlane]) }}" class="flex gap-2 p-3 group-data-collapsed/lane:hidden">
                            @csrf
                            <label for="new-card-{{ $swimlane->id }}" class="sr-only">New card in {{ $swimlane->name }}</label>
                            <input id="new-card-{{ $swimlane->id }}" name="title" maxlength="200" required placeholder="Add a card" class="h-9 min-w-0 grow rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20">
                            <x-button type="submit" variant="primary" title="Add card">
                                <x-icon name="plus" class="size-4" />
                                <span class="sr-only">Add card to {{ $swimlane->name }}</span>
                            </x-button>
                        </form>
                    @else
                        <div class="h-3 group-data-collapsed/lane:hidden"></div>
                    @endif
                </li>
            @endforeach

            @if ($canManage)
                <li class="w-72 shrink-0 rounded-card border border-dashed border-line p-3">
                    <form method="POST" action="{{ route('client.boards.swimlanes.store', ['board' => $board]) }}" class="flex flex-col gap-2">
                        @csrf
                        <label for="new-swimlane" class="text-xs font-medium text-ink">Add a swimlane</label>
                        <input id="new-swimlane" name="name" maxlength="80" required placeholder="For example: Review" class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20">
                        <x-button type="submit" size="sm">Add swimlane</x-button>
                    </form>
                </li>
            @endif
        </ol>
    </div>

    @if ($swimlanes->isEmpty() && ! $canManage)
        <p class="text-sm">This board has no swimlanes.</p>
    @endif

    @if ($archivedSwimlanes->isNotEmpty())
        <x-card title="Archived swimlanes" icon="document-text" class="mt-4 max-w-md">
            <ul class="divide-y divide-line">
                @foreach ($archivedSwimlanes as $swimlane)
                    <li class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                        <span class="min-w-0 truncate text-sm text-ink">{{ $swimlane->name }}</span>
                        @if ($canManage)
                            <form method="POST" action="{{ route('client.boards.swimlanes.restore', ['board' => $board, 'swimlane' => $swimlane]) }}">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" size="sm">Restore<span class="sr-only"> {{ $swimlane->name }}</span></x-button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    @include('client.boards.archived-cards', ['open' => $showArchivedCards ?? false, 'search' => $archivedSearch ?? ''])

    {{-- The open card, when this page was opened at the card's own URL. --}}
    @if ($openCard)
        @include('client.boards.card-panel')
    @endif
</x-layouts.dashboard>
