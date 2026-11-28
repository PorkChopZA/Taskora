{{--
    The label of the card drawer's first tab: Edit (Details when read-only), with an icon when the card has a
    description and one when it has a due date (red when overdue). Screen readers hear both as text.
    Needs: $card, $editable, $today.
--}}
{{ $editable ? 'Edit' : 'Details' }}
@if ($card->description)
    <x-icon name="document-text" class="ms-1 inline-block size-3.5 align-[-2px]" data-tab-icon="description" />
    <span class="sr-only">, has a description</span>
@endif
@if ($card->due_on)
    <x-icon name="calendar" @class(['ms-1 inline-block size-3.5 align-[-2px]', 'text-danger' => $card->isOverdue($today)]) data-tab-icon="due-date" />
    <span class="sr-only">, due {{ $card->due_on->format('j M Y') }}{{ $card->isOverdue($today) ? ' (overdue)' : '' }}</span>
@endif
