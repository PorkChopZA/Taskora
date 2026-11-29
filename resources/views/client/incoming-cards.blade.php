{{--
    The Overview's incoming cards chart (ADR-24). Rendered in the Overview, and on its own by
    IncomingCardsController for app.js to swap in when a filter changes. The filters are a GET form to the
    Overview, so they work without JavaScript too.
--}}
@php
    $segment = 'flex cursor-pointer items-center rounded-lg border border-transparent px-3 py-1.5 transition-colors duration-200 hover:text-ink has-checked:border-line has-checked:bg-white has-checked:text-ink has-focus-visible:ring-2 has-focus-visible:ring-primary/40';
@endphp

<div data-incoming-cards>
    <form
        method="GET"
        action="{{ route('client.home') }}"
        data-auto-submit
        data-incoming-cards-form
        data-incoming-cards-url="{{ route('client.incoming-cards') }}"
        class="mb-3 flex flex-wrap items-center gap-2"
    >
        <fieldset class="flex rounded-lg bg-surface-muted p-1 text-xs font-medium text-ink-muted">
            <legend class="sr-only">Time range</legend>
            @foreach (App\Enums\IncomingRange::cases() as $option)
                <label class="{{ $segment }}">
                    <input type="radio" name="range" value="{{ $option->value }}" class="sr-only" @checked($range === $option)>
                    {{ $option->label() }}
                </label>
            @endforeach
        </fieldset>

        <fieldset class="flex rounded-lg bg-surface-muted p-1 text-xs font-medium text-ink-muted">
            <legend class="sr-only">Cards</legend>
            <label class="{{ $segment }}">
                <input type="radio" name="scope" value="all" class="sr-only" @checked($scope === 'all')>
                All cards
            </label>
            <label class="{{ $segment }}">
                <input type="radio" name="scope" value="mine" class="sr-only" @checked($scope === 'mine')>
                Assigned to me
            </label>
        </fieldset>

        <label for="incoming-board" class="sr-only">Board</label>
        <select id="incoming-board" name="board" class="h-9 max-w-48 rounded-lg border border-line bg-white px-2 text-xs font-medium text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
            <option value="">All boards</option>
            @foreach ($boards as $option)
                <option value="{{ $option->id }}" @selected($board?->is($option))>{{ $option->name }}</option>
            @endforeach
        </select>

        <x-button type="submit" size="sm" data-auto-submit-button>Show</x-button>

        <p class="ms-auto text-xs font-medium uppercase tracking-wide text-ink-muted">
            {{ $from->format('j F') }} — {{ $to->format('j F') }}
        </p>
    </form>

    <x-card class="mb-4 transition-opacity duration-200 [[aria-busy=true]_&]:opacity-50">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <div class="shrink-0 sm:w-32">
                <p class="text-sm">{{ $scope === 'mine' ? 'Assigned to me' : 'Incoming cards' }}</p>
                <p class="text-3xl font-semibold text-ink" data-incoming-total>{{ $total }}</p>
                <p class="truncate text-xxs">{{ $board?->name ?? 'All boards' }}</p>
            </div>

            <x-line-chart
                :points="$points"
                :label="$scope === 'mine' ? 'Cards assigned to me' : 'Incoming cards'"
                class="grow pt-4"
            />
        </div>
    </x-card>
</div>
