<x-layouts.dashboard title="{{ $openCard ? $openCard->title.' · ' : '' }}{{ $board->name }} · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading :title="$board->name" :subtitle="$client->name" icon="folder" />
    </x-slot:leading>

    <x-slot:actions>
        <x-button :href="route('client.boards.index')">All boards</x-button>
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
         Members can drag cards between swimlanes and drag swimlanes by their name; the Move to menu and the
         swimlane menu do the same without a mouse. --}}
    <div class="-mx-4 overflow-x-auto px-4 pb-4 md:-mx-6 md:px-6">
        <ol class="flex items-start gap-4" aria-label="Swimlanes" data-board @if ($canEdit) data-board-editable @endif>
            @foreach ($swimlanes as $swimlane)
                <li
                    class="flex w-72 shrink-0 flex-col rounded-card border border-line bg-surface-muted/60"
                    data-swimlane="{{ $swimlane->id }}"
                    data-move-url="{{ route('client.boards.swimlanes.move', ['board' => $board, 'swimlane' => $swimlane]) }}"
                >
                    <div class="flex items-center gap-2 px-3 pt-3 pb-2">
                        <h2
                            @class(['min-w-0 grow truncate text-sm font-medium text-ink', 'cursor-grab active:cursor-grabbing' => $canEdit])
                            @if ($canEdit) data-swimlane-handle title="Drag to move {{ $swimlane->name }}" @endif
                            data-swimlane-name
                        >{{ $swimlane->name }}</h2>
                        <span class="rounded-full bg-white px-1.5 text-xxs font-medium" title="{{ $swimlane->cards->count() }} cards" data-card-count>{{ $swimlane->cards->count() }}</span>

                        @if ($canEdit)
                            <details class="relative">
                                <summary class="flex size-7 cursor-pointer list-none items-center justify-center rounded-lg hover:bg-white [&::-webkit-details-marker]:hidden">
                                    <x-icon name="ellipsis-vertical" class="size-4" />
                                    <span class="sr-only">Options for {{ $swimlane->name }}</span>
                                </summary>
                                <div class="absolute right-0 z-10 mt-1 flex w-56 flex-col gap-3 rounded-lg border border-line bg-white p-3 shadow-lg">
                                    <form method="POST" action="{{ route('client.boards.swimlanes.update', ['board' => $board, 'swimlane' => $swimlane]) }}" class="flex flex-col gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <label for="rename-{{ $swimlane->id }}" class="text-xs font-medium text-ink">Rename</label>
                                        <input id="rename-{{ $swimlane->id }}" name="name" value="{{ $swimlane->name }}" maxlength="80" required class="h-8 rounded-lg border border-line px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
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

                    <ol class="flex min-h-10 flex-col gap-2 px-3" aria-label="Cards in {{ $swimlane->name }}" data-cards="{{ $swimlane->id }}">
                        @foreach ($swimlane->cards as $card)
                            <li data-card="{{ $card->id }}" @if ($canEdit) data-move-url="{{ route('client.boards.cards.move', ['board' => $board, 'card' => $card]) }}" @endif>
                                <a
                                    href="{{ route('client.boards.cards.show', ['board' => $board, 'card' => $card]) }}"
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
                        <form method="POST" action="{{ route('client.boards.swimlanes.cards.store', ['board' => $board, 'swimlane' => $swimlane]) }}" class="flex gap-2 p-3">
                            @csrf
                            <label for="new-card-{{ $swimlane->id }}" class="sr-only">New card in {{ $swimlane->name }}</label>
                            <input id="new-card-{{ $swimlane->id }}" name="title" maxlength="200" required placeholder="Add a card" class="h-8 min-w-0 grow rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20">
                            <x-button type="submit" variant="primary" title="Add card">
                                <x-icon name="plus" class="size-4" />
                                <span class="sr-only">Add card to {{ $swimlane->name }}</span>
                            </x-button>
                        </form>
                    @else
                        <div class="h-3"></div>
                    @endif
                </li>
            @endforeach

            @if ($canEdit)
                <li class="w-72 shrink-0 rounded-card border border-dashed border-line p-3">
                    <form method="POST" action="{{ route('client.boards.swimlanes.store', ['board' => $board]) }}" class="flex flex-col gap-2">
                        @csrf
                        <label for="new-swimlane" class="text-xs font-medium text-ink">Add a swimlane</label>
                        <input id="new-swimlane" name="name" maxlength="80" required placeholder="For example: Review" class="h-8 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20">
                        <x-button type="submit" size="sm">Add swimlane</x-button>
                    </form>
                </li>
            @endif
        </ol>
    </div>

    @if ($swimlanes->isEmpty() && ! $canEdit)
        <p class="text-sm">This board has no swimlanes.</p>
    @endif

    @if ($archivedSwimlanes->isNotEmpty() || $archivedCards->isNotEmpty())
        <div class="mt-4 grid max-w-4xl gap-4 md:grid-cols-2">
            @if ($archivedSwimlanes->isNotEmpty())
                <x-card title="Archived swimlanes" icon="document-text">
                    <ul class="divide-y divide-line">
                        @foreach ($archivedSwimlanes as $swimlane)
                            <li class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                <span class="min-w-0 truncate text-sm text-ink">{{ $swimlane->name }}</span>
                                @if ($canEdit)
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

            @if ($archivedCards->isNotEmpty())
                <x-card title="Archived cards" icon="document-text">
                    <ul class="divide-y divide-line">
                        @foreach ($archivedCards as $card)
                            <li class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                <a href="{{ route('client.boards.cards.show', ['board' => $board, 'card' => $card]) }}" class="min-w-0 truncate text-sm text-ink hover:underline">{{ $card->title }}</a>
                                <span class="shrink-0 text-xxs">{{ $card->swimlane->name }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>
    @endif

    {{-- The open card: a panel over the board, at its own URL. Escape or the close button goes back to the board. --}}
    @if ($openCard)
        <a href="{{ route('client.boards.show', ['board' => $board]) }}" class="fixed inset-0 z-40 bg-black/30" aria-hidden="true" tabindex="-1"></a>
        <aside
            role="dialog"
            aria-modal="true"
            aria-labelledby="card-panel-title"
            data-card-panel
            class="fixed inset-y-0 right-0 z-50 flex w-full max-w-md flex-col overflow-y-auto border-l border-line bg-white"
        >
            <div class="flex h-nav shrink-0 items-center justify-between gap-2 border-b border-line px-6">
                <div class="min-w-0">
                    <p id="card-panel-title" class="truncate text-sm font-semibold text-ink">{{ $openCard->title }}</p>
                    <p class="truncate text-xs">In {{ $openCard->swimlane->name }}@if ($openCard->creator) · added by {{ $openCard->creator->name }}@endif</p>
                </div>
                <x-button variant="icon" :href="route('client.boards.show', ['board' => $board])" data-card-panel-close>
                    <x-icon name="x-mark" class="size-4" />
                    <span class="sr-only">Close card</span>
                </x-button>
            </div>

            <div class="flex flex-col gap-6 p-6">
                @if ($openCard->isArchived())
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-warning-soft px-3 py-2 text-xs text-ink">
                        <span>This card is archived.</span>
                        @if ($canEdit)
                            <form method="POST" action="{{ route('client.boards.cards.restore', ['board' => $board, 'card' => $openCard]) }}">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" size="sm">Restore card</x-button>
                            </form>
                        @endif
                    </div>
                @endif

                @if ($canEdit && ! $openCard->isArchived())
                    <form method="POST" action="{{ route('client.boards.cards.update', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-4">
                        @csrf
                        @method('PATCH')
                        <x-form.field name="title" label="Title" :value="$openCard->title" maxlength="200" required autofocus />
                        <x-form.textarea name="description" label="Description" :value="$openCard->description" rows="6" maxlength="5000" />
                        <x-form.field name="due_on" label="Due date" type="date" :value="$openCard->due_on?->format('Y-m-d')" />
                        <div>
                            <x-button type="submit" variant="primary">Save card</x-button>
                        </div>
                    </form>

                    <div class="flex flex-col gap-3 border-t border-line pt-6">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-medium text-ink">Labels</p>
                            <a href="{{ route('client.boards.edit', ['board' => $board]) }}#labels" class="text-xs font-medium text-primary hover:underline">Manage labels</a>
                        </div>
                        @if ($labels->isEmpty())
                            <p class="text-xs">This board has no labels yet.</p>
                        @else
                            <form method="POST" action="{{ route('client.boards.cards.labels.update', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-3">
                                @csrf
                                @method('PUT')
                                <fieldset class="flex flex-wrap gap-2">
                                    <legend class="sr-only">Labels on this card</legend>
                                    @foreach ($labels as $label)
                                        <label class="flex cursor-pointer items-center gap-1.5 rounded-full border border-line py-0.5 ps-1.5 pe-2 text-xs has-checked:border-primary">
                                            <input type="checkbox" name="label_ids[]" value="{{ $label->id }}" class="size-3.5 accent-primary" @checked($openCard->labels->contains($label))>
                                            <span class="size-2.5 rounded-full {{ $label->colour->swatchClasses() }}" aria-hidden="true"></span>
                                            {{ $label->name }}
                                        </label>
                                    @endforeach
                                </fieldset>
                                <div>
                                    <x-button type="submit" size="sm">Save labels</x-button>
                                </div>
                            </form>
                        @endif
                        @error('label_ids')
                            <p class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    @php($items = $openCard->checklistItems)
                    @php($done = $items->filter->isCompleted()->count())
                    <div id="checklist" class="flex flex-col gap-3 border-t border-line pt-6">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-medium text-ink">Checklist</p>
                            @if ($items->isNotEmpty())
                                <span class="text-xs">{{ $done }}/{{ $items->count() }} done</span>
                            @endif
                        </div>
                        @if ($items->isNotEmpty())
                            <div class="h-1.5 overflow-hidden rounded-full bg-surface-muted" role="progressbar" aria-label="Checklist progress" aria-valuemin="0" aria-valuemax="{{ $items->count() }}" aria-valuenow="{{ $done }}">
                                <div @class(['h-full rounded-full', 'bg-success' => $done === $items->count(), 'bg-primary' => $done < $items->count()]) style="width: {{ round($done / $items->count() * 100) }}%"></div>
                            </div>
                            <ul class="flex flex-col gap-1">
                                @foreach ($items as $item)
                                    <li class="group flex items-center gap-2 rounded-lg px-1 py-0.5 hover:bg-surface-muted">
                                        <form method="POST" action="{{ route('client.boards.cards.checklist.update', ['board' => $board, 'card' => $openCard, 'checklistItem' => $item]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="completed" value="{{ $item->isCompleted() ? 0 : 1 }}">
                                            <button type="submit" role="checkbox" aria-checked="{{ $item->isCompleted() ? 'true' : 'false' }}" aria-label="{{ $item->isCompleted() ? 'Untick' : 'Tick' }} {{ $item->body }}"
                                                @class(['flex size-4 items-center justify-center rounded border', 'border-success bg-success text-white' => $item->isCompleted(), 'border-line bg-white' => ! $item->isCompleted()])>
                                                @if ($item->isCompleted())
                                                    <svg viewBox="0 0 16 16" class="size-3" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                @endif
                                            </button>
                                        </form>
                                        <span @class(['min-w-0 grow text-sm break-words', 'text-ink-subtle line-through' => $item->isCompleted(), 'text-ink' => ! $item->isCompleted()])>{{ $item->body }}</span>
                                        <span class="flex shrink-0 items-center opacity-60 group-hover:opacity-100 focus-within:opacity-100">
                                            @unless ($loop->first)
                                                <form method="POST" action="{{ route('client.boards.cards.checklist.move', ['board' => $board, 'card' => $openCard, 'checklistItem' => $item]) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="direction" value="up">
                                                    <button type="submit" class="rounded px-1 text-xs hover:bg-white" title="Move up">↑<span class="sr-only"> Move {{ $item->body }} up</span></button>
                                                </form>
                                            @endunless
                                            @unless ($loop->last)
                                                <form method="POST" action="{{ route('client.boards.cards.checklist.move', ['board' => $board, 'card' => $openCard, 'checklistItem' => $item]) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="direction" value="down">
                                                    <button type="submit" class="rounded px-1 text-xs hover:bg-white" title="Move down">↓<span class="sr-only"> Move {{ $item->body }} down</span></button>
                                                </form>
                                            @endunless
                                            <form method="POST" action="{{ route('client.boards.cards.checklist.destroy', ['board' => $board, 'card' => $openCard, 'checklistItem' => $item]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded px-1 text-danger hover:bg-white" title="Remove">
                                                    <x-icon name="x-mark" class="size-3.5" />
                                                    <span class="sr-only">Remove {{ $item->body }}</span>
                                                </button>
                                            </form>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <form method="POST" action="{{ route('client.boards.cards.checklist.store', ['board' => $board, 'card' => $openCard]) }}" class="flex gap-2">
                            @csrf
                            <label for="new-checklist-item" class="sr-only">New checklist item</label>
                            <input id="new-checklist-item" name="body" maxlength="{{ App\Models\ChecklistItem::MAX_LENGTH }}" required placeholder="Add an item" class="h-8 min-w-0 grow rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20">
                            <x-button type="submit" size="sm">Add</x-button>
                        </form>
                        @if ($errors->checklist->has('body'))
                            <p class="text-xs text-danger">{{ $errors->checklist->first('body') }}</p>
                        @endif
                    </div>

                    <div class="flex flex-col gap-3 border-t border-line pt-6">
                        <p class="text-xs font-medium text-ink">Assigned to</p>
                        @if ($openCard->assignees->isEmpty())
                            <p class="text-xs">Nobody yet.</p>
                        @else
                            <ul class="flex flex-col gap-2">
                                @foreach ($openCard->assignees as $assignee)
                                    <li class="flex items-center justify-between gap-2">
                                        <span class="flex min-w-0 items-center gap-2">
                                            <x-avatar :name="$assignee->name" />
                                            <span class="truncate text-sm text-ink">{{ $assignee->name }}@if ($assignee->is(auth()->user())) <span class="text-xs text-ink-muted">(you)</span>@endif</span>
                                        </span>
                                        <form method="POST" action="{{ route('client.boards.cards.assignees.destroy', ['board' => $board, 'card' => $openCard, 'assignee' => $assignee]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-button type="submit" variant="icon" title="Unassign {{ $assignee->name }}">
                                                <x-icon name="x-mark" class="size-4" />
                                                <span class="sr-only">Unassign {{ $assignee->name }}</span>
                                            </x-button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @php($unassigned = $members->reject(fn ($member) => $openCard->assignees->contains($member)))
                        @if ($unassigned->isNotEmpty())
                            <form method="POST" action="{{ route('client.boards.cards.assignees.store', ['board' => $board, 'card' => $openCard]) }}" class="flex gap-2">
                                @csrf
                                <label for="assign-user" class="sr-only">Person to assign</label>
                                <select id="assign-user" name="user_id" class="h-8 min-w-0 grow rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                    @foreach ($unassigned as $member)
                                        <option value="{{ $member->id }}">{{ $member->name }}@if ($member->is(auth()->user())) (you)@endif</option>
                                    @endforeach
                                </select>
                                <x-button type="submit">Assign</x-button>
                            </form>
                        @endif
                        @error('user_id')
                            <p class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <form method="POST" action="{{ route('client.boards.cards.move', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-3 border-t border-line pt-6">
                        @csrf
                        @method('PATCH')
                        <p class="text-xs font-medium text-ink">Move to</p>
                        <div class="flex gap-2">
                            <label for="move-swimlane" class="sr-only">Swimlane</label>
                            <select id="move-swimlane" name="swimlane_id" class="h-8 min-w-0 grow rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                @foreach ($swimlanes as $swimlane)
                                    <option value="{{ $swimlane->id }}" @selected($swimlane->is($openCard->swimlane))>{{ $swimlane->name }}</option>
                                @endforeach
                            </select>
                            <label for="move-position" class="sr-only">Position</label>
                            <select id="move-position" name="position" class="h-8 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                <option value="top">At the top</option>
                                <option value="bottom" selected>At the bottom</option>
                            </select>
                        </div>
                        @error('swimlane_id')
                            <p class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                        <div>
                            <x-button type="submit">Move card</x-button>
                        </div>
                    </form>

                    <form method="POST" action="{{ route('client.boards.cards.archive', ['board' => $board, 'card' => $openCard]) }}" class="border-t border-line pt-6">
                        @csrf
                        <x-button type="submit" class="text-danger">Archive card</x-button>
                    </form>
                @else
                    <dl class="flex flex-col gap-4 text-sm">
                        <div>
                            <dt class="text-xs font-medium text-ink">Description</dt>
                            <dd class="mt-1 whitespace-pre-line">{{ $openCard->description ?? 'No description.' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink">Labels</dt>
                            <dd class="mt-1">{{ $openCard->labels->pluck('name')->join(', ') ?: 'None' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink">Checklist</dt>
                            <dd class="mt-1">
                                @forelse ($openCard->checklistItems as $item)
                                    <span class="block">{{ $item->isCompleted() ? '☑' : '☐' }} {{ $item->body }}</span>
                                @empty
                                    None
                                @endforelse
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink">Assigned to</dt>
                            <dd class="mt-1">{{ $openCard->assignees->pluck('name')->join(', ', ' and ') ?: 'Nobody' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink">Due date</dt>
                            <dd class="mt-1">{{ $openCard->due_on?->format('j F Y') ?? 'None' }}</dd>
                        </div>
                    </dl>
                @endif

                {{-- Comments and history (ADR-12), newest first. --}}
                <section id="activity" class="flex flex-col gap-4 border-t border-line pt-6" aria-labelledby="activity-heading">
                    <h3 id="activity-heading" class="text-xs font-medium text-ink">Activity</h3>

                    @if ($canEdit && ! $openCard->isArchived())
                        <form method="POST" action="{{ route('client.boards.cards.comments.store', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-2">
                            @csrf
                            <x-form.textarea name="body" label="Add a comment" rows="3" maxlength="{{ App\Models\CardComment::MAX_LENGTH }}" required />
                            <div>
                                <x-button type="submit" size="sm" variant="primary">Comment</x-button>
                            </div>
                        </form>
                    @endif

                    @if ($timeline->isEmpty())
                        <p class="text-xs">No activity yet.</p>
                    @else
                        <ol class="flex flex-col gap-4">
                            @foreach ($timeline as $entry)
                                @if ($entry instanceof App\Models\CardComment)
                                    <li class="flex gap-2" id="comment-{{ $entry->id }}">
                                        <x-avatar :name="$entry->author?->name ?? 'Former member'" />
                                        <div class="min-w-0 grow">
                                            <p class="text-xs">
                                                <span class="font-medium text-ink">{{ $entry->author?->name ?? 'Former member' }}</span>
                                                · <x-time :at="$entry->created_at" relative />
                                                @if ($entry->edited_at) · edited @endif
                                            </p>
                                            <p class="mt-1 rounded-lg bg-surface-muted px-3 py-2 text-sm break-words whitespace-pre-line text-ink">{{ $entry->body }}</p>

                                            @if ($canEdit && ! $openCard->isArchived())
                                                <div class="mt-1 flex items-start gap-3 text-xs">
                                                    @can('update', $entry)
                                                        <details class="grow">
                                                            <summary class="cursor-pointer font-medium text-primary">Edit</summary>
                                                            <form method="POST" action="{{ route('client.boards.cards.comments.update', ['board' => $board, 'card' => $openCard, 'comment' => $entry]) }}" class="mt-2 flex flex-col gap-2">
                                                                @csrf
                                                                @method('PATCH')
                                                                <label for="edit-{{ $entry->id }}" class="sr-only">Edit comment</label>
                                                                <textarea id="edit-{{ $entry->id }}" name="body" rows="3" maxlength="{{ App\Models\CardComment::MAX_LENGTH }}" required class="w-full rounded-lg border border-line bg-white px-2.5 py-1.5 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">{{ $entry->body }}</textarea>
                                                                <div>
                                                                    <x-button type="submit" size="sm">Save comment</x-button>
                                                                </div>
                                                            </form>
                                                        </details>
                                                    @endcan
                                                    @can('delete', $entry)
                                                        <form method="POST" action="{{ route('client.boards.cards.comments.destroy', ['board' => $board, 'card' => $openCard, 'comment' => $entry]) }}">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="font-medium text-danger hover:underline">Delete<span class="sr-only"> comment</span></button>
                                                        </form>
                                                    @endcan
                                                </div>
                                            @endif
                                        </div>
                                    </li>
                                @else
                                    <li class="flex items-start gap-2 text-xs">
                                        <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-surface-muted">
                                            <x-icon name="clock" class="size-3" />
                                        </span>
                                        <p class="min-w-0">
                                            <span class="font-medium text-ink">{{ $entry->user?->name ?? 'Someone' }}</span>
                                            {{ $entry->description() }}
                                            · <x-time :at="$entry->created_at" relative />
                                        </p>
                                    </li>
                                @endif
                            @endforeach
                        </ol>
                    @endif
                </section>
            </div>
        </aside>
    @endif
</x-layouts.dashboard>
