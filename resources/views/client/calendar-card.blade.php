{{-- One card on the calendar: its title, opening the card drawer. Overdue cards are shown in red. Needs: $card, $today. --}}
<a
    href="{{ route('client.boards.cards.show', ['board' => $card->board, 'card' => $card]) }}"
    data-card-id="{{ $card->number }}"
    title="{{ $card->title }} · {{ $card->board->name }} · {{ $card->swimlane->name }}"
    @class([
        'block truncate rounded-md px-1.5 py-0.5 text-xs font-medium hover:underline',
        'bg-danger-soft text-danger' => $card->isOverdue($today),
        'bg-primary/10 text-primary' => ! $card->isOverdue($today),
    ])
>
    <x-priority-dot :priority="$card->priority" class="me-0.5 align-middle" />{{ $card->title }}@if ($card->isOverdue($today))<span class="sr-only"> (overdue)</span>@endif
</a>
