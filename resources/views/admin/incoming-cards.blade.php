{{--
    The platform administrators' incoming cards, activity and files charts: new cards, changes to cards and files
    uploaded (ADR-36) in every
    customer, or one customer and one of its boards, under one set of filters. Rendered on the dashboard, and on
    its own by Admin\IncomingCardsController for app.js to swap in when a filter changes. The filters are a GET
    form to the dashboard, so they work without JavaScript too.
--}}
@php
    $segment = 'flex cursor-pointer items-center rounded-lg border border-transparent px-3 py-1.5 transition-colors duration-200 hover:text-ink has-checked:border-line has-checked:bg-white has-checked:text-ink has-focus-visible:ring-2 has-focus-visible:ring-primary/40';
    $select = 'h-9 max-w-48 rounded-lg border border-line bg-white px-2 text-xs font-medium text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20';
    $clientNames = $clients->pluck('name', 'id');
@endphp

<div data-incoming-cards>
    <form
        method="GET"
        action="{{ route('dashboard') }}"
        data-auto-submit
        data-incoming-cards-form
        data-incoming-cards-url="{{ route('admin.incoming-cards') }}"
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

        <label for="incoming-client" class="sr-only">Customer</label>
        <select id="incoming-client" name="client" class="{{ $select }}">
            <option value="">All customers</option>
            @foreach ($clients as $option)
                <option value="{{ $option->id }}" @selected($client?->is($option))>{{ $option->name }}</option>
            @endforeach
        </select>

        <label for="incoming-board" class="sr-only">Board</label>
        <select id="incoming-board" name="board" class="{{ $select }}">
            <option value="">All boards</option>
            @foreach ($boards->groupBy('client_id') as $clientId => $clientBoards)
                <optgroup label="{{ $clientNames[$clientId] }}">
                    @foreach ($clientBoards as $option)
                        <option value="{{ $option->id }}" @selected($board?->is($option))>{{ $option->name }}</option>
                    @endforeach
                </optgroup>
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
                <p class="text-sm">Incoming cards</p>
                <p class="text-3xl font-semibold text-ink" data-incoming-total>{{ $total }}</p>
                <p class="truncate text-xxs" data-incoming-scope>{{ $client?->name ?? 'All customers' }} · {{ $board?->name ?? 'All boards' }}</p>
            </div>

            <x-line-chart :points="$points" label="Incoming cards" class="grow pt-4" />
        </div>
    </x-card>

    <x-card class="mb-4 transition-opacity duration-200 [[aria-busy=true]_&]:opacity-50" data-activity-chart>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <div class="shrink-0 sm:w-32">
                <p class="text-sm">Activity</p>
                <p class="text-3xl font-semibold text-ink" data-activity-total>{{ $activityTotal }}</p>
                <p class="truncate text-xxs">{{ $activityTotal === 1 ? 'change' : 'changes' }} to cards</p>
            </div>

            <x-line-chart :points="$activityPoints" label="Changes to cards" class="grow pt-4" />
        </div>
    </x-card>

    <x-card class="mb-4 transition-opacity duration-200 [[aria-busy=true]_&]:opacity-50" data-uploads-chart>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <div class="shrink-0 sm:w-32">
                <p class="text-sm">Files uploaded</p>
                <p class="text-3xl font-semibold text-ink" data-uploads-total>{{ $uploadTotal }}</p>
                <p class="truncate text-xxs" data-uploads-size>{{ Illuminate\Support\Number::fileSize($uploadBytes, precision: 1) }} in all</p>
            </div>

            <x-line-chart :points="$uploadPoints" label="Files uploaded" class="grow pt-4" />
        </div>
    </x-card>
</div>
