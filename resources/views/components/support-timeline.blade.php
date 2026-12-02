{{--
    A support ticket's timeline (ADR-31), oldest first. Pass the entries from App\Support\TicketTimeline::for(),
    which already leaves internal entries out for the client's side. forAdmin shows administrators' names and
    marks internal entries; the client's side sees "Support team".
--}}
@props(['timeline', 'forAdmin' => false])

@php
    use App\Enums\TicketAuthor;
    use App\Enums\TicketMessageKind;
    use App\Support\TicketTimeline;
@endphp

<ol class="flex flex-col gap-3" data-ticket-timeline>
    @foreach ($timeline as $entry)
        @php $name = TicketTimeline::authorName($entry, $forAdmin); @endphp
        @if ($entry->kind === TicketMessageKind::Comment || $entry->kind === TicketMessageKind::Note)
            <li @class([
                'rounded-lg border p-3',
                'border-line bg-white' => $entry->kind === TicketMessageKind::Comment && $entry->author === TicketAuthor::Client,
                'border-primary/20 bg-primary/5' => $entry->kind === TicketMessageKind::Comment && $entry->author === TicketAuthor::Admin,
                'border-warning/30 bg-warning-soft' => $entry->kind === TicketMessageKind::Note,
            ]) data-ticket-entry="{{ $entry->kind->value }}">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <x-avatar :name="$name" size="xs" />
                    <span class="font-semibold text-ink">{{ $name }}</span>
                    @if ($forAdmin && $entry->author === TicketAuthor::Admin && $entry->kind === TicketMessageKind::Comment)
                        <x-chip tone="primary">Support team</x-chip>
                    @endif
                    @if ($entry->kind === TicketMessageKind::Note)
                        <x-chip tone="warning"><x-icon name="shield-check" class="size-3" /> Internal note</x-chip>
                    @endif
                    <span class="ms-auto text-ink-subtle"><x-time :at="$entry->created_at" relative /></span>
                </div>
                <p class="mt-2 text-sm whitespace-pre-line text-ink">{{ $entry->body }}</p>
            </li>
        @else
            <li class="flex flex-wrap items-center gap-2 px-1 text-xs" data-ticket-entry="{{ $entry->kind->value }}">
                <x-icon :name="$entry->kind === TicketMessageKind::Status ? 'flag' : 'users'" class="size-3.5 text-ink-subtle" />
                @if ($entry->kind === TicketMessageKind::Status)
                    <span>{{ $name }} moved the ticket to</span>
                    <x-chip :tone="$entry->status->tone()">{{ $entry->status->label() }}</x-chip>
                @else
                    <span>{{ $name }} {{ $entry->assignee ? 'assigned the ticket to '.$entry->assignee->name : 'unassigned the ticket' }}</span>
                    <x-chip tone="warning">Internal</x-chip>
                @endif
                <span class="ms-auto text-ink-subtle"><x-time :at="$entry->created_at" relative /></span>
            </li>
        @endif
    @endforeach
</ol>
