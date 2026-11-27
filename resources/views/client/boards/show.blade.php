<x-layouts.dashboard title="{{ $board->name }} · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading :title="$board->name" :subtitle="$client->name" icon="folder" />
    </x-slot:leading>

    <x-slot:actions>
        <x-button :href="route('client.boards.index')">All boards</x-button>
        @can('update', $board)
            <x-button :href="route('client.boards.edit', ['board' => $board])">Rename</x-button>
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

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    @if ($board->isArchived())
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-warning-soft px-3 py-2 text-xs text-ink">
            <span class="flex items-center gap-2">
                <x-icon name="exclamation-triangle" class="size-4 text-warning" />
                This board was archived on {{ $board->archived_at->format('j M Y') }}.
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

    <x-card class="max-w-xl">
        <div class="flex flex-col items-center gap-2 py-8 text-center">
            <p class="text-sm font-medium text-ink">Swimlanes and cards are coming next</p>
            <p class="text-xs">This board will hold swimlanes such as To do, Doing and Done, with cards you move between them.</p>
        </div>
    </x-card>
</x-layouts.dashboard>
