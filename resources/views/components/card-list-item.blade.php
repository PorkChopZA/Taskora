{{-- One card in a dashboard list: its title (linking to the card), where it lives, and an optional trailing slot. Long titles wrap. --}}
@props(['card'])

<li class="flex items-center justify-between gap-2 py-2.5 first:pt-0 last:pb-0">
    <a href="{{ route('client.boards.cards.show', ['board' => $card->board, 'card' => $card]) }}" data-card-id="{{ $card->number }}" class="group min-w-0">
        <span class="flex min-w-0 items-start gap-1.5">
            <x-priority-dot :priority="$card->priority" class="mt-[5px]" />
            <span class="min-w-0 text-sm text-ink wrap-anywhere group-hover:underline">{{ $card->title }}</span>
        </span>
        <span class="block text-xs wrap-anywhere">{{ $card->board->name }} · {{ $card->swimlane->name }}</span>
    </a>
    {{ $slot }}
</li>
