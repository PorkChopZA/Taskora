{{--
    The card drawer (plan Phases 4 to 10). Rendered inside the board page when a card's own URL is opened,
    and on its own by CardPanelController, which app.js loads into any client page without leaving it.
    Needs: $board, $openCard, $timeline, $canEdit, $canManage, $today, $labels, $members, $swimlanes.
--}}
    <a href="{{ route('client.boards.show', ['board' => $board]) }}" class="fixed inset-0 z-40 bg-black/30" aria-hidden="true" tabindex="-1" data-card-panel-backdrop></a>
    <aside
        role="dialog"
        aria-modal="true"
        aria-labelledby="card-panel-title"
        data-card-panel
        class="fixed inset-y-0 right-0 z-50 flex w-full max-w-4xl flex-col overflow-y-auto border-l border-line bg-white"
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

        {{-- Where the card is on the board: one node per swimlane, filled up to the card's swimlane. Clicking a
             node moves the card to the bottom of that swimlane, through the same move endpoint as Move to. --}}
        @php($laneIndex = $swimlanes->search(fn ($lane) => $lane->is($openCard->swimlane)))
        @php($canMoveHere = $canEdit && ! $openCard->isArchived())
        @if ($swimlanes->count() > 1)
            @php($progress = $laneIndex === false ? 0 : $laneIndex / ($swimlanes->count() - 1))
            <nav aria-label="Progress through the board's swimlanes" class="shrink-0 border-b border-line px-6 pt-4 pb-3" data-card-progress>
                <div class="relative">
                    <div class="absolute inset-x-2 top-2 h-1 -translate-y-1/2 rounded-full bg-line" aria-hidden="true"></div>
                    <div class="absolute left-2 top-2 h-1 -translate-y-1/2 rounded-full bg-primary transition-all" style="width: calc((100% - 1rem) * {{ $progress }})" aria-hidden="true"></div>

                    <ol class="relative flex justify-between gap-2">
                        @foreach ($swimlanes as $index => $lane)
                            @php($isCurrent = $index === $laneIndex)
                            @php($isDone = $laneIndex !== false && $index < $laneIndex)
                            @php($nodeClasses = [
                                'flex size-4 items-center justify-center rounded-full border-2 transition-colors',
                                'border-primary bg-primary ring-4 ring-primary/20' => $isCurrent,
                                'border-primary bg-primary' => $isDone,
                                'border-line bg-white' => ! $isCurrent && ! $isDone,
                            ])
                            <li @class([
                                'flex min-w-0 flex-1 flex-col gap-1.5',
                                'items-start' => $loop->first,
                                'items-end' => $loop->last,
                                'items-center' => ! $loop->first && ! $loop->last,
                            ]) data-progress-lane="{{ $lane->id }}">
                                @if ($isCurrent || ! $canMoveHere)
                                    <span @class($nodeClasses) @if ($isCurrent) aria-current="step" @endif></span>
                                @else
                                    <form method="POST" action="{{ route('client.boards.cards.move', ['board' => $board, 'card' => $openCard]) }}" class="flex">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="swimlane_id" value="{{ $lane->id }}">
                                        <input type="hidden" name="position" value="bottom">
                                        <button type="submit" title="Move to {{ $lane->name }}" @class([...$nodeClasses, 'cursor-pointer hover:border-primary hover:ring-4 hover:ring-primary/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary'])>
                                            <span class="sr-only">Move to {{ $lane->name }}</span>
                                        </button>
                                    </form>
                                @endif
                                <span @class([
                                    'max-w-28 truncate text-xxs',
                                    'font-semibold text-primary' => $isCurrent,
                                    'text-ink' => $isDone,
                                ]) title="{{ $lane->name }}">{{ $lane->name }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </nav>
        @endif

        <div class="flex flex-col gap-6 p-6">
            @if ($openCard->isArchived())
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-warning-soft px-3 py-2 text-xs text-ink">
                    <span>This card is archived.</span>
                    @if ($canManage)
                        <form method="POST" action="{{ route('client.boards.cards.restore', ['board' => $board, 'card' => $openCard]) }}">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" size="sm">Restore card</x-button>
                        </form>
                    @endif
                </div>
            @endif

            {{-- Two columns on wide screens: the card's content on the left, people and actions on the right.
                 On small screens the content comes first. --}}
            <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_15rem] lg:items-start">
                <div class="flex min-w-0 flex-col gap-6">
            @if ($canEdit && ! $openCard->isArchived())
                <form method="POST" action="{{ route('client.boards.cards.update', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-4">
                    @csrf
                    @method('PATCH')
                    <x-form.field name="title" label="Title" :value="$openCard->title" maxlength="200" required autofocus />
                    <x-form.rich-text name="description" label="Description" :value="$openCard->description" />
                    <x-form.field name="due_on" label="Due date" type="date" :value="$openCard->due_on?->format('Y-m-d')" />
                    <div>
                        <x-button type="submit" variant="primary">Save card</x-button>
                    </div>
                </form>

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
                        <input id="new-checklist-item" name="body" maxlength="{{ App\Models\ChecklistItem::MAX_LENGTH }}" required placeholder="Add an item" class="h-9 min-w-0 grow rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20">
                        <x-button type="submit" size="sm">Add</x-button>
                    </form>
                    @if ($errors->checklist->has('body'))
                        <p class="text-xs text-danger">{{ $errors->checklist->first('body') }}</p>
                    @endif
                </div>

            @else
                <dl class="flex flex-col gap-4 text-sm">
                    <div>
                        <dt class="text-xs font-medium text-ink">Description</dt>
                        <dd class="rich-text mt-1">
                                @if ($openCard->description)
                                    {{-- Cleaned on save by App\Casts\SanitizedHtml (ADR-15); the only unescaped output. --}}
                                    {!! $openCard->description !!}
                                @else
                                    No description.
                                @endif
                            </dd>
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

                @if ($canEdit && ! $openCard->isArchived())
                    <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-3 rounded-lg border border-line p-3">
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
                        <form method="POST" action="{{ route('client.boards.cards.assignees.store', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-2">
                            @csrf
                            <label for="assign-user" class="sr-only">Person to assign</label>
                            <select id="assign-user" name="user_id" class="h-9 min-w-0 grow rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                @foreach ($unassigned as $member)
                                    <option value="{{ $member->id }}">{{ $member->name }}@if ($member->is(auth()->user())) (you)@endif</option>
                                @endforeach
                            </select>
                            <x-button type="submit" size="sm" class="w-full">Assign</x-button>
                        </form>
                    @endif
                    @error('user_id')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-3 rounded-lg border border-line p-3">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-medium text-ink">Labels</p>
                        @if ($canManage)
                            <a href="{{ route('client.boards.edit', ['board' => $board]) }}#labels" class="text-xs font-medium text-primary hover:underline">Manage labels</a>
                        @endif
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
                                <x-button type="submit" size="sm" class="w-full">Save labels</x-button>
                            </div>
                        </form>
                    @endif
                    @error('label_ids')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <form method="POST" action="{{ route('client.boards.cards.move', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-3 rounded-lg border border-line p-3">
                    @csrf
                    @method('PATCH')
                    <p class="text-xs font-medium text-ink">Move to</p>
                    <div class="flex flex-col gap-2">
                        <label for="move-swimlane" class="sr-only">Swimlane</label>
                        <select id="move-swimlane" name="swimlane_id" class="h-9 w-full rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                            @foreach ($swimlanes as $swimlane)
                                <option value="{{ $swimlane->id }}" @selected($swimlane->is($openCard->swimlane))>{{ $swimlane->name }}</option>
                            @endforeach
                        </select>
                        <label for="move-position" class="sr-only">Position</label>
                        <select id="move-position" name="position" class="h-9 w-full rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                            <option value="top">At the top</option>
                            <option value="bottom" selected>At the bottom</option>
                        </select>
                    </div>
                    @error('swimlane_id')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                    <div>
                        <x-button type="submit" size="sm" class="w-full">Move card</x-button>
                    </div>
                </form>

                @if ($canManage)
                    <form method="POST" action="{{ route('client.boards.cards.archive', ['board' => $board, 'card' => $openCard]) }}">
                        @csrf
                        <x-button type="submit" size="sm" class="w-full text-danger">Archive card</x-button>
                    </form>
                @endif
                    </div>
                @endif
            </div>
        </div>
    </aside>
