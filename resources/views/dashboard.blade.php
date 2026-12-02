<x-layouts.dashboard title="Your clients">
    <x-slot:leading>
        <x-avatar :name="auth()->user()->name" size="lg" />
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-ink">{{ auth()->user()->name }}</p>
            <p class="truncate text-xs font-medium text-ink-muted">Choose a client to work in</p>
        </div>
    </x-slot:leading>

    @can('manage-clients')
        <x-slot:actions>
            <x-button :href="route('admin.clients.index')">
                <x-icon name="building-storefront" class="size-4" />
                Manage clients
            </x-button>
        </x-slot:actions>
    @endcan

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    @if ($incomingCards !== null)
        @include('admin.incoming-cards', $incomingCards)
    @endif

    @if ($openCardsPerCustomer !== null && $openCardsPerCustomer !== [])
        <x-card title="Open cards per customer" icon="chart-bar" class="mb-4" data-open-cards-per-customer>
            <p class="mb-2 text-xs">Cards not archived and not yet in their board's Done swimlane, right now. The filters above don't apply.</p>
            <x-bar-chart :bars="$openCardsPerCustomer" label="Open cards" category="Customer" />
        </x-card>
    @endif

    @if ($memberships->isEmpty())
        <x-card class="max-w-xl">
            <div class="flex flex-col items-center gap-2 py-8 text-center">
                <p class="text-sm font-medium text-ink">You're not in any client yet</p>
                <p class="text-xs">
                    @can('manage-clients')
                        As a platform administrator you can open any client from <a href="{{ route('admin.clients.index') }}" class="font-medium text-primary hover:underline">Manage clients</a>.
                    @else
                        Ask a client administrator to invite you. The invitation arrives by email.
                    @endcan
                </p>
            </div>
        </x-card>
    @else
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($memberships as $membership)
                <li>
                    @if ($membership->client->isSuspended())
                        <div class="flex items-center gap-3 rounded-card border border-line p-3 opacity-60" aria-disabled="true">
                            <x-avatar :name="$membership->client->name" size="lg" />
                            <div class="min-w-0 grow">
                                <p class="truncate text-sm font-medium text-ink">{{ $membership->client->name }}</p>
                                <p class="text-xs">{{ $membership->role->label() }}</p>
                            </div>
                            <x-chip tone="danger">Suspended</x-chip>
                        </div>
                    @else
                        <a href="{{ route('client.home', $membership->client) }}" class="group flex items-center gap-3 rounded-card border border-line p-3 transition-colors hover:bg-surface-muted">
                            <x-avatar :name="$membership->client->name" size="lg" />
                            <div class="min-w-0 grow">
                                <p class="truncate text-sm font-medium text-ink">{{ $membership->client->name }}</p>
                                <p class="text-xs">{{ $membership->role->label() }}</p>
                            </div>
                            <x-icon name="chevron-right" class="size-4 transition-transform group-hover:translate-x-0.5" />
                        </a>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.dashboard>
