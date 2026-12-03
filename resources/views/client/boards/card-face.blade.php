{{--
    What a card shows on the board: labels, a priority dot (not Medium, ADR-20) beside the title, due date, description, checklist and file (ADR-36) markers, and assignees.
    Used inside the card's link on the board, and by the card drawer to send back an updated face after a
    change saved in the background. Needs: $card (with labels and assignees), $today. Checklist and file counts come
    from withCount on the board, or from the loaded checklist items and attachments in the drawer. The hidden
    data-card-filter span carries what the board's filters match on (app.js; BoardController matches the same).
--}}
<span
    hidden
    data-card-filter
    data-filter-priority="{{ $card->priority->value }}"
    data-filter-assignees="{{ implode(' ', $card->assignees->modelKeys()) }}"
    data-filter-labels="{{ implode(' ', $card->labels->modelKeys()) }}"
    data-filter-search="{{ mb_strtolower($card->title) }} #{{ $card->number }}"
></span>
@php($checklistTotal = $card->checklist_items_count ?? $card->checklistItems->count())
@php($checklistDone = $card->completed_checklist_items_count ?? $card->checklistItems->filter->isCompleted()->count())
@php($fileCount = $card->attachments_count ?? $card->attachments->count())
@if ($card->labels->isNotEmpty())
    <span class="mb-1.5 flex flex-wrap gap-1">
        @foreach ($card->labels as $label)
            <span class="rounded-full px-1.5 py-0.5 text-xxs font-medium {{ $label->colour->chipClasses() }}">{{ $label->name }}</span>
        @endforeach
    </span>
@endif
<span class="flex items-start gap-1.5">
    <x-priority-dot :priority="$card->priority" class="mt-1.5" />
    <span class="min-w-0 break-words" data-card-title>{{ $card->title }}</span>
</span>
@if ($card->due_on || $card->description || $card->assignees->isNotEmpty() || $checklistTotal > 0 || $fileCount > 0)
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
        @if ($checklistTotal > 0)
            <x-chip :tone="$checklistDone === $checklistTotal ? 'success' : 'neutral'" class="px-0" title="Checklist: {{ $checklistDone }} of {{ $checklistTotal }} done">
                <x-icon name="check-circle" class="size-3.5" />
                {{ $checklistDone }}/{{ $checklistTotal }}
            </x-chip>
        @endif
        @if ($fileCount > 0)
            <x-chip tone="neutral" class="px-0" title="{{ $fileCount }} {{ Str::plural('file', $fileCount) }} attached" data-card-files>
                <x-icon name="paper-clip" class="size-3.5" />
                {{ $fileCount }}<span class="sr-only"> {{ Str::plural('file', $fileCount) }}</span>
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
