{{-- One card in a dashboard list: its title (linking to the card), where it lives, and an optional trailing slot. --}}
@props(['card'])

<li class="flex items-center justify-between gap-2 py-2.5 first:pt-0 last:pb-0">
    <a href="{{ route('client.boards.cards.show', ['board' => $card->board, 'card' => $card]) }}" data-card-id="{{ $card->number }}" class="group min-w-0">
        <span class="flex min-w-0 items-center gap-1.5">
            <x-priority-dot :priority="$card->priority" />
            <span class="truncate text-sm text-ink group-hover:underline">{{ $card->title }}</span>
        </span>
        <span class="block truncate text-xs">{{ $card->board->name }} · {{ $card->swimlane->name }}</span>
    </a>
    {{ $slot }}
</li>
