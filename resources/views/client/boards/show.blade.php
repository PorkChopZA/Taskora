<x-layouts.dashboard title="{{ $openCard ? $openCard->title.' · ' : '' }}{{ $board->name }} · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading :title="$board->name" :subtitle="$client->name" :icon="$board->icon->value" :icon-classes="$board->iconTileClasses()" />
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

    @if (! $board->isArchived() && ! app(App\Billing\PlanLimits::class)->needsNomination($client) && ! app(App\Billing\PlanLimits::class)->isBoardKept($board))
        {{-- Over the plan's limits, a board that isn't kept is read-only (ADR-34). --}}
        <p class="mb-4 flex items-center gap-2 rounded-lg bg-warning-soft px-3 py-2 text-xs text-ink" data-not-kept>
            <x-icon name="exclamation-triangle" class="size-4 text-warning" />
            {{ $board->name }} isn't kept on {{ $client->name }}'s plan, so it's read-only. Everything on it is still here.
        </p>
    @endif

    @if ($board->description)
        <p class="mb-4 max-w-3xl text-sm">{{ $board->description }}</p>
    @endif

    {{-- Card filters: the cards that don't match are hidden, not removed, so drag and drop still sees every
         card's neighbours. With JavaScript the board filters as you type or choose (app.js) and the address bar
         keeps the filters; without it, Filter reloads the page with them. --}}
    @php($filtering = $cardFilters['search'] !== '' || $cardFilters['priority'] || $cardFilters['assignee'] || $cardFilters['label'])
    @php($cardTotal = $swimlanes->sum(fn ($swimlane) => $swimlane->cards->count()))
    @if ($swimlanes->isNotEmpty())
        <form method="GET" action="{{ route('client.boards.show', ['board' => $board]) }}" role="search" aria-label="Filter cards" class="mb-4 flex flex-wrap items-center gap-2" data-board-filters>
            <div class="relative w-full sm:w-64">
                <x-icon name="magnifying-glass" class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-ink-subtle" />
                <label for="board-filter-search" class="sr-only">Filter cards by title or number</label>
                <input
                    id="board-filter-search"
                    type="search"
                    name="search"
                    value="{{ $cardFilters['search'] }}"
                    placeholder="Filter cards"
                    autocomplete="off"
                    class="h-9 w-full rounded-lg border border-line bg-white ps-8 pe-2 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
            </div>

            <label for="board-filter-priority" class="sr-only">Priority</label>
            <select id="board-filter-priority" name="priority" class="h-9 min-w-0 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                <option value="">Any priority</option>
                @foreach (\App\Enums\CardPriority::cases() as $priority)
                    <option value="{{ $priority->value }}" @selected($cardFilters['priority'] === $priority)>{{ $priority->label() }}</option>
                @endforeach
            </select>

            <label for="board-filter-assignee" class="sr-only">Assigned to</label>
            <select id="board-filter-assignee" name="assignee" class="h-9 max-w-48 min-w-0 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                <option value="">Anyone</option>
                <option value="none" @selected($cardFilters['assignee'] === 'none')>Nobody assigned</option>
                @foreach ($members as $member)
                    <option value="{{ $member->id }}" @selected($cardFilters['assignee'] === $member->id)>{{ $member->name }}</option>
                @endforeach
            </select>

            @if ($labels->isNotEmpty())
                <label for="board-filter-label" class="sr-only">Label</label>
                <select id="board-filter-label" name="label" class="h-9 max-w-48 min-w-0 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                    <option value="">Any label</option>
                    @foreach ($labels as $label)
                        <option value="{{ $label->id }}" @selected($cardFilters['label'] === $label->id)>{{ $label->name }}</option>
                    @endforeach
                </select>
            @endif

            <x-button type="submit" data-board-filters-submit>Filter</x-button>
            <x-button :href="route('client.boards.show', ['board' => $board])" :hidden="! $filtering" data-board-filters-clear>Clear filters</x-button>
            <p @class(['text-xs', 'sr-only' => ! $filtering]) role="status" data-board-filters-summary>
                @if ($filtering)
                    Showing {{ $cardTotal - count($hiddenCardIds) }} of {{ $cardTotal }} cards.
                @endif
            </p>
        </form>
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
    {{-- relative: the scroller must contain its absolutely positioned children (such as sr-only labels), or they
         stretch the page sideways and phones zoom the whole page out (KN-17). --}}
    <div class="relative -mx-4 overflow-x-auto px-4 pb-4 md:-mx-6 md:px-6">
        <ol class="flex items-start gap-4" aria-label="Swimlanes" data-board data-board-id="{{ $board->id }}" @if ($canEdit) data-board-editable @endif>
            @foreach ($swimlanes as $swimlane)
                <li
                    class="group/lane flex w-72 shrink-0 flex-col rounded-card border border-line bg-surface-muted/60 data-collapsed:w-12"
                    data-swimlane="{{ $swimlane->id }}"
                    data-move-url="{{ route('client.boards.swimlanes.move', ['board' => $board, 'swimlane' => $swimlane]) }}"
                >
                    {{-- Double-click the header, or use the toggle, to collapse the swimlane to a narrow strip. Each viewer's
                         choice is remembered in their browser (resources/js/app.js). --}}
                    <div @class([
                        'flex items-center gap-2 px-3 pt-3 pb-2 group-data-collapsed/lane:flex-col group-data-collapsed/lane:px-0 group-data-collapsed/lane:py-3',
                        'mb-2 rounded-t-card group-data-collapsed/lane:mb-0 group-data-collapsed/lane:rounded-card '.$swimlane->colour?->chipClasses() => $swimlane->colour !== null,
                    ]) data-swimlane-header>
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
                            @class(['min-w-0 grow truncate text-sm font-medium select-none group-data-collapsed/lane:grow-0 group-data-collapsed/lane:[writing-mode:vertical-rl]', 'text-ink' => $swimlane->colour === null, 'cursor-grab active:cursor-grabbing' => $canManage])
                            @if ($canManage) data-swimlane-handle title="Drag to move {{ $swimlane->name }}" @endif
                            data-swimlane-name
                        >{{ $swimlane->name }}</h2>
                        @php($shownCount = $swimlane->cards->reject(fn ($card): bool => in_array($card->id, $hiddenCardIds, true))->count())
                        <span class="rounded-full bg-white px-1.5 text-xxs font-medium" title="{{ $shownCount }} cards" data-card-count>{{ $shownCount }}</span>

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
                            <li data-card="{{ $card->id }}" @if (in_array($card->id, $hiddenCardIds, true)) hidden @endif @if ($canEdit) data-move-url="{{ route('client.boards.cards.move', ['board' => $board, 'card' => $card]) }}" @endif>
                                <a
                                    href="{{ route('client.boards.cards.show', ['board' => $board, 'card' => $card]) }}"
                                    data-card-id="{{ $card->number }}"
                                    @class([
                                        'block rounded-lg border bg-white p-2.5 text-sm text-ink shadow-xs transition-colors hover:border-primary/40',
                                        'border-primary ring-2 ring-primary/20' => $openCard?->is($card),
                                        'border-line' => ! $openCard?->is($card),
                                    ])
                                >
                                    @include('client.boards.card-face', ['card' => $card])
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
                {{-- Collapsed to a narrow strip like a collapsed swimlane; double-click it, or use its + button, to open the
                     form (resources/js/app.js). It opens by itself when the name was refused, so the error shows. --}}
                {{-- Renaming a swimlane also sends "name", with a PATCH method field; only the add form's errors open it. --}}
                @php($addSwimlaneOpen = $errors->has('name') && old('_method') === null)
                <li
                    class="group/lane w-72 shrink-0 rounded-card border border-dashed border-line data-collapsed:w-12"
                    data-add-swimlane
                    @unless ($addSwimlaneOpen) data-collapsed @endunless
                >
                    <div class="flex cursor-pointer items-center gap-2 px-3 pt-3 pb-2 select-none group-data-collapsed/lane:flex-col group-data-collapsed/lane:px-0 group-data-collapsed/lane:py-3" data-add-swimlane-header title="Double-click to add a swimlane">
                        <button
                            type="button"
                            class="flex size-5 shrink-0 items-center justify-center rounded-full text-ink-subtle hover:bg-surface-muted hover:text-ink"
                            aria-expanded="{{ $addSwimlaneOpen ? 'true' : 'false' }}"
                            aria-controls="new-swimlane-form"
                            data-add-swimlane-toggle
                        >
                            <x-icon name="plus" class="size-4" />
                            <span class="sr-only">Add a swimlane</span>
                        </button>
                        <span class="text-xs font-medium text-ink group-data-collapsed/lane:text-sm group-data-collapsed/lane:[writing-mode:vertical-rl]" aria-hidden="true">Add a swimlane</span>
                    </div>
                    <form id="new-swimlane-form" method="POST" action="{{ route('client.boards.swimlanes.store', ['board' => $board]) }}" class="flex flex-col gap-2 px-3 pb-3 group-data-collapsed/lane:hidden">
                        @csrf
                        <label for="new-swimlane" class="sr-only">Swimlane name</label>
                        <input id="new-swimlane" name="name" maxlength="80" required placeholder="For example: Review" value="{{ $addSwimlaneOpen ? old('name') : '' }}" class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20">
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
