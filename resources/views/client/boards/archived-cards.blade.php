{{--
    The archived cards drawer on the board page. Opened by the Archived cards button: app.js shows it in place,
    and without JavaScript the button loads ?archived=1, which renders it open. The search box filters by title
    as you type; submitting it filters on the server (?q=). Clicking a card opens it in the card drawer.
    Needs: $board, $archivedCards, $open, $search.
--}}
<div @if (! $open) hidden @endif data-archived-cards>
    <a href="{{ route('client.boards.show', ['board' => $board]) }}" class="fixed inset-0 z-40 bg-black/30" aria-hidden="true" tabindex="-1" data-archived-cards-close></a>
    <aside
        role="dialog"
        aria-modal="true"
        aria-labelledby="archived-cards-title"
        class="fixed inset-y-0 right-0 z-50 flex w-full max-w-md flex-col overflow-y-auto border-l border-line bg-white"
    >
        <div class="flex h-nav shrink-0 items-center justify-between gap-2 border-b border-line px-6">
            <div class="min-w-0">
                <p id="archived-cards-title" class="truncate text-sm font-semibold text-ink">Archived cards</p>
                <p class="truncate text-xs">{{ $board->name }}</p>
            </div>
            <x-button variant="icon" :href="route('client.boards.show', ['board' => $board])" data-archived-cards-close>
                <x-icon name="x-mark" class="size-4" />
                <span class="sr-only">Close archived cards</span>
            </x-button>
        </div>

        <div class="flex flex-col gap-4 p-6">
            <form method="GET" action="{{ route('client.boards.show', ['board' => $board]) }}" role="search">
                <input type="hidden" name="archived" value="1">
                <label for="archived-cards-search" class="sr-only">Search archived cards</label>
                <input
                    id="archived-cards-search"
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Search archived cards"
                    autocomplete="off"
                    data-archived-cards-search
                    class="h-9 w-full rounded-lg border border-line px-3 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-primary focus:ring-2 focus:ring-primary/20"
                >
            </form>

            @if ($archivedCards->isEmpty())
                <p class="text-sm">No archived cards match "{{ $search }}".</p>
            @else
                <ul class="divide-y divide-line" data-archived-cards-list>
                    @foreach ($archivedCards as $card)
                        <li class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0" data-archived-card-title="{{ mb_strtolower($card->title) }}">
                            <a href="{{ route('client.boards.cards.show', ['board' => $board, 'card' => $card]) }}" data-card-id="{{ $card->number }}" class="min-w-0 truncate text-sm text-ink hover:underline">{{ $card->title }}</a>
                            <span class="shrink-0 text-xxs">
                                {{ $card->swimlane->name }} · <x-time :at="$card->archived_at" format="j M Y" />
                            </span>
                        </li>
                    @endforeach
                </ul>
                <p class="text-sm" hidden data-archived-cards-empty>No archived cards match your search.</p>
            @endif
        </div>
    </aside>
</div>
