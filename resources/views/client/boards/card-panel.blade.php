{{--
    The card drawer (plan Phases 4 to 10). Rendered inside the board page when a card's own URL is opened,
    and on its own by CardPanelController, which app.js loads into any client page without leaving it.
    Needs: $board, $openCard (with followers), $timeline, $canEdit, $canManage, $today, $labels, $members,
    $swimlanes, $checklistTemplates (with items_count). Optional: $closeUrl, where closing goes on the card's own
    page (the page a phone opened it from); otherwise closing goes to the board.
--}}
@php($closeHref = ($closeUrl ?? null) ?: route('client.boards.show', ['board' => $board]))
    <a href="{{ $closeHref }}" class="fixed inset-0 z-40 bg-black/30" aria-hidden="true" tabindex="-1" data-card-panel-backdrop></a>
    <aside
        role="dialog"
        aria-modal="true"
        aria-labelledby="card-panel-title"
        data-card-panel
        data-card-panel-id="{{ $openCard->number }}"
        data-card-uuid="{{ $openCard->id }}"
        data-card-swimlane="{{ $openCard->swimlane_id }}"
        tabindex="-1"
        class="fixed inset-y-0 right-0 z-50 flex w-full max-w-4xl flex-col overflow-y-auto border-l border-line bg-white outline-none"
    >
        {{-- On phones the header wraps: the title gets its own line (up to three lines, so a long title never
             widens the page), with the Card ID and buttons below it. From sm up it is one row again. --}}
        <div class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-b border-line px-4 py-3 sm:h-nav sm:flex-nowrap sm:px-6 sm:py-0" data-card-panel-header>
            <div class="min-w-0 basis-full sm:basis-auto sm:grow">
                <p id="card-panel-title" class="text-sm font-semibold text-ink break-words max-sm:line-clamp-3 sm:truncate">{{ $openCard->title }}</p>
                <p class="truncate text-xs" data-panel-section="location">In {{ $openCard->swimlane->name }}@if ($openCard->creator) · added by {{ $openCard->creator->name }}@endif</p>
            </div>
            {{-- The Card ID (ADR-18). Clicking it copies the number and shows a toast (resources/js/app.js). --}}
            <button
                type="button"
                class="shrink-0 rounded-lg px-2 py-1 text-sm text-ink tabular-nums hover:bg-surface-muted"
                title="Copy Card ID"
                data-copy-card-number="{{ $openCard->number }}"
            >
                <span class="sr-only">Card ID </span>{{ $openCard->number }}<span class="sr-only">, copy</span>
            </button>
            <div class="ms-auto flex shrink-0 items-center gap-2">
                {{-- Follow toggle (ADR-26): followers get emails about moves, comments and other changes. --}}
                @php($isFollowing = $openCard->followers->contains(auth()->user()))
                @if ($isFollowing)
                    <form method="POST" action="{{ route('client.boards.cards.followers.destroy', ['board' => $board, 'card' => $openCard, 'follower' => auth()->user()]) }}">
                        @csrf
                        @method('DELETE')
                        <x-button type="submit" size="sm" variant="primary" aria-pressed="true" title="You get emails about this card. Click to unfollow.">
                            <x-icon name="bell" class="size-4" />
                            Following
                        </x-button>
                    </form>
                @elseif (! $openCard->isArchived() && $members->contains(auth()->user()))
                    <form method="POST" action="{{ route('client.boards.cards.followers.store', ['board' => $board, 'card' => $openCard]) }}">
                        @csrf
                        <x-button type="submit" size="sm" aria-pressed="false" title="Get emails about this card.">
                            <x-icon name="bell" class="size-4" />
                            Follow
                        </x-button>
                    </form>
                @endif
                @if ($canManage && ! $openCard->isArchived())
                    <form method="POST" action="{{ route('client.boards.cards.archive', ['board' => $board, 'card' => $openCard]) }}" data-card-archive-form>
                        @csrf
                        <x-button type="submit" size="sm" class="text-danger">Archive card</x-button>
                    </form>
                @endif
                <x-button variant="icon" :href="$closeHref" data-card-panel-close>
                    <x-icon name="x-mark" class="size-4" />
                    <span class="sr-only">Close card</span>
                </x-button>
            </div>
        </div>

        {{-- Where the card is on the board: one node per swimlane, filled up to the card's swimlane. Clicking a
             node moves the card to the bottom of that swimlane, through the same move endpoint as Move to. --}}
        @php($laneIndex = $swimlanes->search(fn ($lane) => $lane->is($openCard->swimlane)))
        @php($canMoveHere = $canEdit && ! $openCard->isArchived())
        @if ($swimlanes->count() > 1)
            @php($progress = $laneIndex === false ? 0 : $laneIndex / ($swimlanes->count() - 1))
            <nav aria-label="Progress through the board's swimlanes" class="shrink-0 border-b border-line px-6 pt-4 pb-3" data-card-progress data-panel-section="progress">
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
                                    <form method="POST" action="{{ route('client.boards.cards.move', ['board' => $board, 'card' => $openCard]) }}" class="flex" data-panel-ajax>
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
            {{-- Messages for changes saved in the background (labels and checklist, see resources/js/app.js). --}}
            <p role="status" class="sr-only" data-card-panel-status></p>
            <p role="alert" hidden class="flex items-center gap-2 rounded-lg bg-danger-soft px-3 py-2 text-xs font-medium text-danger" data-card-panel-error></p>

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
                <div class="flex min-w-0 flex-col gap-4">
                @php($editable = $canEdit && ! $openCard->isArchived())
                @php($items = $openCard->checklistItems)
                @php($done = $items->filter->isCompleted()->count())
                @php($comments = $timeline->filter(fn ($entry) => $entry instanceof App\Models\CardComment)->values())
                @php($logs = $timeline->reject(fn ($entry) => $entry instanceof App\Models\CardComment)->values())
                @php($attachments = $openCard->attachments)
                {{-- Tabs (resources/js/app.js switches them). A link to #comments, #checklist, #attachments or #logs opens that tab. --}}
                {{-- Each tab shows its count; app.js copies the fresh counts in after a background save. --}}
                @php($tabCount = fn (string $key, string $shown, string $spoken, bool $visible): Illuminate\Support\HtmlString => new Illuminate\Support\HtmlString(
                    '<span data-tab-count="'.$key.'" class="ms-1 rounded-full bg-ink/5 px-1.5 py-0.5 text-xxs tabular-nums"'.($visible ? '' : ' hidden').'>'
                    .'<span aria-hidden="true">'.e($shown).'</span><span class="sr-only">, '.e($spoken).'</span></span>'
                ))
                {{-- The Edit tab marks a card that has a description and one that has a due date (red when overdue). --}}
                @php($editLabel = new Illuminate\Support\HtmlString(view('client.boards.edit-tab-label', ['card' => $openCard, 'editable' => $editable, 'today' => $today])->render()))
                <x-tabs id="card-tabs" label="Card sections" :tabs="[
                    $editLabel,
                    new Illuminate\Support\HtmlString('Comments'.$tabCount('comments', (string) $comments->count(), $comments->count().' '.Str::plural('comment', $comments->count()), $comments->isNotEmpty())),
                    new Illuminate\Support\HtmlString('Checklist'.$tabCount('checklist', $done.'/'.$items->count(), $done.' of '.$items->count().' done', $items->isNotEmpty())),
                    new Illuminate\Support\HtmlString('Files'.$tabCount('files', (string) $attachments->count(), $attachments->count().' '.Str::plural('file', $attachments->count()), $attachments->isNotEmpty())),
                    new Illuminate\Support\HtmlString('Logs'.$tabCount('logs', (string) $logs->count(), $logs->count().' '.Str::plural('entry', $logs->count()), $logs->isNotEmpty())),
                ]" />

                <x-tab-panel id="card-tabs" :index="0" class="outline-none">
                    @if ($editable)
                        <form method="POST" action="{{ route('client.boards.cards.update', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-4">
                            @csrf
                            @method('PATCH')
                            {{-- The title reads as text, wrapping when it is long, and becomes a text box when clicked
                                 (resources/js/app.js). Without JavaScript, or after a rejected title, the box shows. --}}
                            <div class="flex flex-col gap-1.5" data-title-field>
                                <button type="button" class="group flex flex-col gap-1.5 text-left" data-title-display hidden>
                                    <span class="text-xs font-medium text-ink">Title</span>
                                    <span class="-mx-2.5 rounded-lg px-2.5 py-1.5 text-sm font-medium text-ink wrap-anywhere group-hover:bg-surface-muted">{{ $openCard->title }}<span class="sr-only"> (edit the title)</span></span>
                                </button>
                                <x-form.field name="title" label="Title" :value="$openCard->title" maxlength="200" required :autofocus="$errors->has('title')" data-title-edit />
                            </div>
                            <x-form.rich-text name="description" label="Description" :value="$openCard->description" />
                            <x-form.field name="due_on" label="Due date" type="date" :value="$openCard->due_on?->format('Y-m-d')" />
                            <div>
                                <x-button type="submit" variant="primary">Save card</x-button>
                            </div>
                        </form>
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
                                <dt class="text-xs font-medium text-ink">Priority</dt>
                                <dd class="mt-1"><x-priority-chip :priority="$openCard->priority" always /></dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-ink">Labels</dt>
                                <dd class="mt-1">{{ $openCard->labels->pluck('name')->join(', ') ?: 'None' }}</dd>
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
                </x-tab-panel>

                <x-tab-panel id="card-tabs" :index="1" class="outline-none">
                    {{-- Comments (ADR-12), newest first. --}}
                    <section id="comments" class="flex flex-col gap-4" aria-label="Comments">
                        @if ($canEdit && ! $openCard->isArchived())
                            <form method="POST" action="{{ route('client.boards.cards.comments.store', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-2">
                                @csrf
                                <x-form.textarea name="body" label="Add a comment" rows="3" maxlength="{{ App\Models\CardComment::MAX_LENGTH }}" required />
                                <div>
                                    <x-button type="submit" size="sm" variant="primary">Comment</x-button>
                                </div>
                            </form>
                        @endif

                        {{-- Outside comment requests (ADR-38): ask someone without an account for one comment. --}}
                        @php($commentRequests = $openCard->commentRequests)
                        @if (($canEdit && ! $openCard->isArchived()) || $commentRequests->isNotEmpty())
                            <div class="flex flex-col gap-3 rounded-lg border border-line p-3" data-comment-requests>
                                @if ($canEdit && ! $openCard->isArchived() && ! ($canRequestComments ?? false))
                                    {{-- Not on this plan (ADR-39); requests already sent are still listed below. --}}
                                    <p class="text-xs text-ink" data-comment-requests-unavailable>
                                        Asking people outside your team for a comment isn't included in your plan.
                                        @can('manage-members', $board->client)
                                            <a href="{{ route('client.plan.show') }}" class="font-medium text-primary hover:underline">See plans</a>
                                        @else
                                            An administrator can change the plan.
                                        @endcan
                                    </p>
                                @elseif ($canEdit && ! $openCard->isArchived())
                                    <details @if ($errors->getBag('commentRequest')->any()) open @endif>
                                        <summary class="cursor-pointer text-xs font-medium text-primary">Request a comment from someone outside</summary>
                                        <form method="POST" action="{{ route('client.boards.cards.comment-requests.store', ['board' => $board, 'card' => $openCard]) }}" class="mt-3 flex flex-col gap-3">
                                            @csrf
                                            <p class="text-xs">They get an email with your reason and a link. They don't need an account, can comment once, and then the card is read-only for them. The link works for {{ App\Models\CommentRequest::EXPIRES_AFTER_DAYS }} days.</p>
                                            <x-form.field name="recipient_email" label="Their email address" type="email" maxlength="254" autocomplete="off" required bag="commentRequest" />
                                            <x-form.textarea name="reason" label="Why you're asking" rows="3" maxlength="{{ App\Models\CommentRequest::REASON_MAX_LENGTH }}" required bag="commentRequest" hint="Shown first in the email and on the card they see." />
                                            <fieldset class="flex flex-col gap-1.5">
                                                <legend class="text-xs font-medium text-ink">What they can see</legend>
                                                @foreach (['show_title' => 'Title', 'show_description' => 'Description', 'show_comments' => 'Comments made so far'] as $field => $fieldLabel)
                                                    <label class="flex items-center gap-2 text-sm text-ink">
                                                        <input type="checkbox" name="{{ $field }}" value="1" @checked($errors->getBag('commentRequest')->any() && old($field)) class="size-4 rounded accent-primary">
                                                        {{ $fieldLabel }}
                                                    </label>
                                                @endforeach
                                            </fieldset>
                                            <div>
                                                <x-button type="submit" size="sm" variant="primary">Send request</x-button>
                                            </div>
                                        </form>
                                    </details>
                                @endif

                                @if ($commentRequests->isNotEmpty())
                                    <ul class="flex flex-col gap-2" aria-label="Comment requests">
                                        @foreach ($commentRequests as $commentRequest)
                                            <li class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                                                <span class="min-w-0 font-medium break-all text-ink">{{ $commentRequest->recipient_email }}</span>
                                                <x-chip :tone="match ($commentRequest->statusLabel()) { 'Commented' => 'success', 'Waiting' => 'primary', default => 'neutral' }">{{ $commentRequest->statusLabel() }}</x-chip>
                                                <span>asked by {{ $commentRequest->requester?->name ?? 'a former member' }} · <x-time :at="$commentRequest->created_at" relative /></span>
                                                @can('revoke', $commentRequest)
                                                    <form method="POST" action="{{ route('client.boards.cards.comment-requests.destroy', ['board' => $board, 'card' => $openCard, 'commentRequest' => $commentRequest]) }}" class="ms-auto">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="font-medium text-danger hover:underline">Revoke<span class="sr-only"> the request to {{ $commentRequest->recipient_email }}</span></button>
                                                    </form>
                                                @endcan
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endif

                        @if ($comments->isEmpty())
                            <p class="text-xs">No comments yet.</p>
                        @else
                            <ol class="flex flex-col gap-4">
                                @foreach ($comments as $entry)
                                    <li class="flex gap-2" id="comment-{{ $entry->id }}">
                                        <x-avatar :name="$entry->authorName()" />
                                        <div class="min-w-0 grow">
                                            <p class="text-xs">
                                                <span class="font-medium break-all text-ink">{{ $entry->authorName() }}</span>
                                                @if ($entry->isFromOutside()) <x-chip tone="warning" title="Sent through an outside comment request">Outside</x-chip> @endif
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
                                @endforeach
                            </ol>
                        @endif
                    </section>
                </x-tab-panel>

                <x-tab-panel id="card-tabs" :index="2" class="outline-none">
                    @if ($editable)
                        <div id="checklist" class="flex flex-col gap-3" data-panel-section="checklist">
                            @if ($items->isNotEmpty())
                                <p class="text-xs">{{ $done }} of {{ $items->count() }} done</p>
                            @endif
                            @if ($items->isNotEmpty())
                                <div class="h-1.5 overflow-hidden rounded-full bg-surface-muted" role="progressbar" aria-label="Checklist progress" aria-valuemin="0" aria-valuemax="{{ $items->count() }}" aria-valuenow="{{ $done }}">
                                    <div @class(['h-full rounded-full', 'bg-success' => $done === $items->count(), 'bg-primary' => $done < $items->count()]) style="width: {{ round($done / $items->count() * 100) }}%"></div>
                                </div>
                                <ul class="flex flex-col gap-1">
                                    @foreach ($items as $item)
                                        <li class="group flex items-center gap-2 rounded-lg px-1 py-0.5 hover:bg-surface-muted">
                                            <form method="POST" action="{{ route('client.boards.cards.checklist.update', ['board' => $board, 'card' => $openCard, 'checklistItem' => $item]) }}" data-panel-ajax>
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="completed" value="{{ $item->isCompleted() ? 0 : 1 }}">
                                                <button type="submit" id="tick-{{ $item->id }}" role="checkbox" aria-checked="{{ $item->isCompleted() ? 'true' : 'false' }}" aria-label="{{ $item->isCompleted() ? 'Untick' : 'Tick' }} {{ $item->body }}"
                                                    @class(['flex size-4 items-center justify-center rounded border', 'border-success bg-success text-white' => $item->isCompleted(), 'border-line bg-white' => ! $item->isCompleted()])>
                                                    @if ($item->isCompleted())
                                                        <svg viewBox="0 0 16 16" class="size-3" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                    @endif
                                                </button>
                                            </form>
                                            <span @class(['min-w-0 grow text-sm break-words', 'text-ink-subtle line-through' => $item->isCompleted(), 'text-ink' => ! $item->isCompleted()])>{{ $item->body }}</span>
                                            <span class="flex shrink-0 items-center opacity-60 group-hover:opacity-100 focus-within:opacity-100">
                                                @unless ($loop->first)
                                                    <form method="POST" action="{{ route('client.boards.cards.checklist.move', ['board' => $board, 'card' => $openCard, 'checklistItem' => $item]) }}" data-panel-ajax>
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="direction" value="up">
                                                        <button type="submit" id="up-{{ $item->id }}" class="rounded px-1 text-xs hover:bg-white" title="Move up">↑<span class="sr-only"> Move {{ $item->body }} up</span></button>
                                                    </form>
                                                @endunless
                                                @unless ($loop->last)
                                                    <form method="POST" action="{{ route('client.boards.cards.checklist.move', ['board' => $board, 'card' => $openCard, 'checklistItem' => $item]) }}" data-panel-ajax>
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="direction" value="down">
                                                        <button type="submit" id="down-{{ $item->id }}" class="rounded px-1 text-xs hover:bg-white" title="Move down">↓<span class="sr-only"> Move {{ $item->body }} down</span></button>
                                                    </form>
                                                @endunless
                                                <form method="POST" action="{{ route('client.boards.cards.checklist.destroy', ['board' => $board, 'card' => $openCard, 'checklistItem' => $item]) }}" data-panel-ajax>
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
                            <form method="POST" action="{{ route('client.boards.cards.checklist.store', ['board' => $board, 'card' => $openCard]) }}" class="flex gap-2" data-panel-ajax>
                                @csrf
                                <label for="new-checklist-item" class="sr-only">New checklist item</label>
                                <input id="new-checklist-item" name="body" maxlength="{{ App\Models\ChecklistItem::MAX_LENGTH }}" required placeholder="Add an item" class="h-9 min-w-0 grow rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20">
                                <x-button type="submit" size="sm">Add</x-button>
                            </form>
                            @if ($errors->checklist->has('body'))
                                <p class="text-xs text-danger">{{ $errors->checklist->first('body') }}</p>
                            @endif

                            {{-- Checklist templates (ADR-19): the search box filters the dropdown (resources/js/app.js). --}}
                            @if ($checklistTemplates->isNotEmpty())
                                <form method="POST" action="{{ route('client.boards.cards.checklist-template.store', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-2 border-t border-line pt-3" data-panel-ajax data-template-picker>
                                    @csrf
                                    <p class="text-xs font-medium text-ink">Add from template</p>
                                    <label for="template-search" class="sr-only">Search templates</label>
                                    <input id="template-search" type="search" hidden autocomplete="off" placeholder="Search templates" data-template-search class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20">
                                    <div class="flex gap-2">
                                        <label for="checklist-template" class="sr-only">Template</label>
                                        <select id="checklist-template" name="checklist_template_id" required class="h-9 min-w-0 grow rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                            @foreach ($checklistTemplates as $template)
                                                <option value="{{ $template->id }}" data-template-name="{{ mb_strtolower($template->name) }}">{{ $template->name }} ({{ $template->items_count }} {{ Str::plural('item', $template->items_count) }})</option>
                                            @endforeach
                                        </select>
                                        <x-button type="submit" size="sm">Add</x-button>
                                    </div>
                                    <p class="text-xs" hidden data-template-none>No templates match.</p>
                                    @if ($errors->checklist->has('checklist_template_id'))
                                        <p class="text-xs text-danger">{{ $errors->checklist->first('checklist_template_id') }}</p>
                                    @endif
                                </form>
                            @endif
                        </div>
                    @elseif ($items->isEmpty())
                        <p id="checklist" class="text-sm">No checklist.</p>
                    @else
                        <ul id="checklist" class="flex flex-col gap-1 text-sm">
                            @foreach ($items as $item)
                                <li @class(['text-ink-subtle line-through' => $item->isCompleted(), 'text-ink' => ! $item->isCompleted()])>
                                    {{ $item->isCompleted() ? '☑' : '☐' }} {{ $item->body }}
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-tab-panel>

                <x-tab-panel id="card-tabs" :index="3" class="outline-none">
                    {{-- Attachments (ADR-36): screenshots, PDFs and office documents. Choosing, dropping or pasting files
                         uploads them in the background (app.js); without JavaScript the form posts. Refreshed after saves. --}}
                    <section id="attachments" class="flex flex-col gap-3" aria-label="Files" data-panel-section="attachments">
                        @if ($editable && $canUpload)
                            <form method="POST" action="{{ route('client.boards.cards.attachments.store', ['board' => $board, 'card' => $openCard]) }}" enctype="multipart/form-data"
                                class="flex flex-col items-center gap-1.5 rounded-lg border-2 border-dashed border-line px-4 py-5 text-center text-xs transition-colors data-dragging:border-primary data-dragging:bg-primary/5"
                                data-attachment-form data-attachment-max-mb="{{ App\Models\Attachment::maxMegabytes() }}">
                                @csrf
                                <x-icon name="document-text" class="size-6 text-ink-subtle" />
                                <p>
                                    <label for="attachment-file" class="cursor-pointer font-medium text-primary hover:underline">Choose a file</label>,
                                    drag files here or paste a screenshot.
                                </p>
                                <p class="text-ink-subtle">Images, PDFs and office documents, up to {{ App\Models\Attachment::maxMegabytes() }} MB each.</p>
                                <input id="attachment-file" type="file" name="file" multiple required class="sr-only" data-attachment-input
                                    accept="{{ collect(App\Models\Attachment::EXTENSIONS)->map(fn (string $extension): string => '.'.$extension)->implode(',') }}">
                                @error('file', 'attachments')
                                    <p class="text-danger" role="alert">{{ $message }}</p>
                                @enderror
                                {{-- With JavaScript, choosing a file uploads it at once. --}}
                                <noscript><x-button type="submit" size="sm" class="mt-1">Upload</x-button></noscript>
                            </form>
                        @elseif ($editable)
                            <p class="rounded-lg bg-surface-muted px-3 py-2 text-xs text-ink" data-attachments-unavailable>
                                Attaching files isn't included in your plan.
                                @can('manage-members', $board->client)
                                    <a href="{{ route('client.plan.show') }}" class="font-medium text-primary hover:underline">See plans</a>
                                @else
                                    An administrator can change the plan.
                                @endcan
                            </p>
                        @endif

                        @if ($attachments->isEmpty())
                            <p class="text-xs">No files yet.</p>
                        @else
                            <ul class="flex flex-col gap-2">
                                @foreach ($attachments as $attachment)
                                    @php($attachment->setRelation('card', $openCard->setRelation('board', $board)))
                                    @php($fileUrl = route('client.boards.cards.attachments.show', ['board' => $board, 'card' => $openCard, 'attachment' => $attachment]))
                                    <li class="flex items-center gap-3 rounded-lg border border-line p-2" data-attachment="{{ $attachment->id }}">
                                        @if ($attachment->isImage())
                                            <a href="{{ $fileUrl }}?preview=1" target="_blank" rel="noopener" class="shrink-0">
                                                <img src="{{ $fileUrl }}?preview=1" alt="" loading="lazy" class="size-12 rounded bg-surface-muted object-cover">
                                                <span class="sr-only">Open {{ $attachment->original_name }}</span>
                                            </a>
                                        @else
                                            <span class="flex size-12 shrink-0 items-center justify-center rounded bg-surface-muted text-ink-subtle">
                                                <x-icon name="document-text" class="size-5" />
                                            </span>
                                        @endif
                                        <div class="min-w-0 grow">
                                            <a href="{{ $fileUrl }}" class="block truncate text-sm font-medium text-ink hover:text-primary hover:underline">{{ $attachment->original_name }}</a>
                                            <p class="text-xs">
                                                {{ Illuminate\Support\Number::fileSize($attachment->size_bytes, precision: 1) }}
                                                · {{ $attachment->uploader?->name ?? 'Former member' }}
                                                · <x-time :at="$attachment->created_at" relative />
                                            </p>
                                        </div>
                                        @can('delete', $attachment)
                                            <form method="POST" action="{{ route('client.boards.cards.attachments.destroy', ['board' => $board, 'card' => $openCard, 'attachment' => $attachment]) }}" data-panel-ajax>
                                                @csrf
                                                @method('DELETE')
                                                <x-button type="submit" variant="icon" class="text-ink-subtle hover:text-danger" aria-label="Remove {{ $attachment->original_name }}">
                                                    <x-icon name="x-mark" class="size-4" />
                                                </x-button>
                                            </form>
                                        @endcan
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                </x-tab-panel>

                <x-tab-panel id="card-tabs" :index="4" class="outline-none">
                    {{-- The card's history (ADR-12), newest first. Refreshed after background saves. --}}
                    <section id="logs" aria-label="Logs" data-panel-section="logs">
                        @if ($logs->isEmpty())
                            <p class="text-xs">Nothing has happened to this card yet.</p>
                        @else
                            <ol class="flex flex-col gap-3">
                                @foreach ($logs as $entry)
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
                                @endforeach
                            </ol>
                        @endif
                    </section>
                </x-tab-panel>
                </div>

                <div class="flex flex-col gap-4">
                @if ($editable)
                {{-- Priority (ADR-20): saved as soon as it changes; the button is only needed without JavaScript. --}}
                <div class="flex flex-col gap-3 rounded-lg border border-line p-3" data-panel-section="priority">
                    <div class="flex items-center justify-between gap-2">
                        <label for="card-priority" class="text-xs font-medium text-ink">Priority</label>
                        <x-priority-chip :priority="$openCard->priority" always />
                    </div>
                    <form method="POST" action="{{ route('client.boards.cards.priority.update', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-2" data-panel-ajax data-auto-submit>
                        @csrf
                        @method('PUT')
                        <select id="card-priority" name="priority" class="h-9 w-full rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                            @foreach (App\Enums\CardPriority::cases() as $priority)
                                <option value="{{ $priority->value }}" @selected($openCard->priority === $priority)>{{ $priority->label() }}</option>
                            @endforeach
                        </select>
                        <noscript>
                            <x-button type="submit" size="sm" class="w-full">Save priority</x-button>
                        </noscript>
                    </form>
                </div>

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

                    {{-- Members not kept on an over-limit plan can't be given new work (ADR-34). --}}
                    @php($unkeptIds = app(App\Billing\PlanLimits::class)->unkeptMemberIds($board->client))
                    @php($unassigned = $members->reject(fn ($member) => $openCard->assignees->contains($member) || in_array($member->id, $unkeptIds, true)))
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
                @endif

                {{-- Followers (ADR-26). You can always unfollow yourself; adding or removing others needs edit rights. --}}
                <div class="flex flex-col gap-3 rounded-lg border border-line p-3" data-panel-section="followers">
                    <p class="text-xs font-medium text-ink">Followers</p>
                    @if ($openCard->followers->isEmpty())
                        <p class="text-xs">Nobody follows this card.</p>
                    @else
                        <ul class="flex flex-col gap-2">
                            @foreach ($openCard->followers as $follower)
                                <li class="flex items-center justify-between gap-2">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <x-avatar :name="$follower->name" />
                                        <span class="truncate text-sm text-ink">{{ $follower->name }}@if ($follower->is(auth()->user())) <span class="text-xs text-ink-muted">(you)</span>@endif</span>
                                    </span>
                                    @if ($editable || $follower->is(auth()->user()))
                                        <form method="POST" action="{{ route('client.boards.cards.followers.destroy', ['board' => $board, 'card' => $openCard, 'follower' => $follower]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-button type="submit" variant="icon" title="Remove {{ $follower->name }} as a follower">
                                                <x-icon name="x-mark" class="size-4" />
                                                <span class="sr-only">Remove {{ $follower->name }} as a follower</span>
                                            </x-button>
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @php($notFollowing = $members->reject(fn ($member) => $openCard->followers->contains($member)))
                    @if ($editable && $notFollowing->isNotEmpty())
                        <form method="POST" action="{{ route('client.boards.cards.followers.store', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-2">
                            @csrf
                            <label for="add-follower" class="sr-only">Person to add as a follower</label>
                            <select id="add-follower" name="follower_id" class="h-9 min-w-0 grow rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                @foreach ($notFollowing as $member)
                                    <option value="{{ $member->id }}">{{ $member->name }}@if ($member->is(auth()->user())) (you)@endif</option>
                                @endforeach
                            </select>
                            <x-button type="submit" size="sm" class="w-full">Add follower</x-button>
                        </form>
                    @endif
                    @error('follower_id')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                @if ($editable)
                <div class="flex flex-col gap-3 rounded-lg border border-line p-3" data-panel-section="labels">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-medium text-ink">Labels</p>
                        @if ($canManage)
                            <a href="{{ route('client.boards.edit', ['board' => $board]) }}#labels" class="text-xs font-medium text-primary hover:underline">Manage labels</a>
                        @endif
                    </div>
                    @if ($labels->isEmpty())
                        <p class="text-xs">This board has no labels yet.</p>
                    @else
                        {{-- Saved as soon as a label is ticked or unticked; the button is only needed without JavaScript. --}}
                        <form method="POST" action="{{ route('client.boards.cards.labels.update', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-3" data-panel-ajax data-auto-submit>
                            @csrf
                            @method('PUT')
                            <fieldset class="flex flex-wrap gap-2">
                                <legend class="sr-only">Labels on this card</legend>
                                @foreach ($labels as $label)
                                    <label class="flex cursor-pointer items-center gap-1.5 rounded-full border border-line py-0.5 ps-1.5 pe-2 text-xs has-checked:border-primary">
                                        <input type="checkbox" id="card-label-{{ $label->id }}" name="label_ids[]" value="{{ $label->id }}" class="size-3.5 accent-primary" @checked($openCard->labels->contains($label))>
                                        <span class="size-2.5 rounded-full {{ $label->colour->swatchClasses() }}" aria-hidden="true"></span>
                                        {{ $label->name }}
                                    </label>
                                @endforeach
                            </fieldset>
                            <noscript>
                                <x-button type="submit" size="sm" class="w-full">Save labels</x-button>
                            </noscript>
                        </form>
                    @endif
                    @error('label_ids')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <form method="POST" action="{{ route('client.boards.cards.move', ['board' => $board, 'card' => $openCard]) }}" class="flex flex-col gap-3 rounded-lg border border-line p-3" data-panel-ajax data-panel-section="move">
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

                @endif
                </div>
            </div>
        </div>

        {{-- The card as it now looks on the board, swapped in by app.js after a background save. --}}
        <template data-card-face-template>@include('client.boards.card-face', ['card' => $openCard])</template>
    </aside>
