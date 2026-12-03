{{--
    App navigation (ADR-4). Inside a client (`/{client}/...`) it shows that client's pages and a switcher
    back to the client list; elsewhere it shows the client list. Items without a route are planned screens:
    they render as dimmed text until their page exists. The Platform section is shown only to platform
    administrators (ADR-6).
    The bottom block shows the signed-in user and the sign-out button.
--}}
@php
    $user = auth()->user();
    // Only client pages (`client.*` routes) count; admin pages also bind a {client} but aren't inside it.
    $client = request()->routeIs('client.*') ? request()->route('client') : null;

    if ($client) {
        $mainItems = [
            ['label' => 'Overview', 'icon' => 'squares-2x2', 'route' => 'client.home'],
            ['label' => 'Boards', 'icon' => 'folder', 'route' => 'client.boards.index', 'active' => 'client.boards.*'],
            ['label' => 'My tasks', 'icon' => 'clipboard-document-check', 'route' => 'client.my-tasks'],
            ['label' => 'Calendar', 'icon' => 'calendar', 'route' => 'client.calendar'],
        ];

        // Reports (ADR-32): shown to anyone who may open at least one of them.
        if (collect(App\Enums\Report::cases())->contains(fn (App\Enums\Report $report): bool => Gate::allows('view-report', [$client, $report]))) {
            $mainItems[] = ['label' => 'Reports', 'icon' => 'chart-bar', 'route' => 'client.reports.index', 'active' => 'client.reports.*'];
        }

        if (Gate::allows('manage-members', $client)) {
            $mainItems[] = ['label' => 'Members', 'icon' => 'user-group', 'route' => 'client.members.index', 'active' => 'client.members.*'];
        }

        // The client's plan and payments (ADR-33): client administrators.
        if (Gate::allows('manage-members', $client)) {
            $mainItems[] = ['label' => 'Plan', 'icon' => 'credit-card', 'route' => 'client.plan.show', 'active' => 'client.plan.*'];
        }

        if (Gate::allows('manage-checklist-templates', $client)) {
            $mainItems[] = ['label' => 'Checklist templates', 'icon' => 'clipboard-document-check', 'route' => 'client.checklist-templates.index', 'active' => 'client.checklist-templates.*'];
        }
    } else {
        $mainItems = [
            ['label' => 'Your clients', 'icon' => 'squares-2x2', 'route' => 'dashboard'],
        ];
    }

    $platformItems = [
        ['label' => 'Clients', 'icon' => 'building-storefront', 'route' => 'admin.clients.index', 'active' => 'admin.clients.*'],
        ['label' => 'Plans', 'icon' => 'credit-card', 'route' => 'admin.plans.index', 'active' => 'admin.plans.*'],
        ['label' => 'Billing', 'icon' => 'document-text', 'route' => 'admin.billing.index', 'active' => 'admin.billing.*'],
    ];

    if (Gate::allows('manage-clients')) {
        // New tickets no administrator has opened yet (ADR-31).
        $newTickets = App\Models\SupportTicket::query()->where('status', App\Enums\TicketStatus::New)->whereHas('client')->count();
        $platformItems[] = ['label' => 'Support', 'icon' => 'lifebuoy', 'route' => 'admin.support.index', 'active' => 'admin.support.*', 'count' => $newTickets, 'countLabel' => 'new'];
    }

    $footerItems = [
        ['label' => 'Settings', 'icon' => 'cog-6-tooth', 'route' => null],
    ];

    // Support tickets to the platform administrators (ADR-31); outside a client there is no client to ask for.
    if ($client) {
        // The count is the tickets they opened that someone else changed since they last looked.
        $changedTickets = $client->supportTickets()->getQuery()->changedSinceSeenBy($user)->count();
        $footerItems[] = ['label' => 'Support', 'icon' => 'lifebuoy', 'route' => 'client.support.index', 'active' => 'client.support.*', 'count' => $changedTickets, 'countLabel' => 'changed'];
    }
@endphp

<aside
    id="app-sidebar"
    data-sidebar
    class="fixed inset-y-0 left-0 z-40 flex w-sidebar -translate-x-full flex-col overflow-y-auto border-r border-line bg-white transition-transform duration-300 data-open:translate-x-0 md:translate-x-0"
>
    <div class="flex h-nav shrink-0 items-center gap-2 p-4 md:p-6">
        <a href="{{ route('dashboard') }}" class="group flex min-w-0 items-center gap-2">
            <x-brand-mark />
            <span class="min-w-0">
                <span class="block text-sm font-bold text-ink">{{ config('app.name') }}</span>
                <span class="block truncate text-xs font-medium text-ink-muted">{{ $client?->name ?? 'Task management' }}</span>
            </span>
        </a>

        <x-button variant="icon" class="ms-auto md:hidden" data-sidebar-close>
            <x-icon name="x-mark" class="size-4" />
            <span class="sr-only">Close menu</span>
        </x-button>
    </div>

    <hr class="mx-2 border-line">

    @if ($client)
        <a href="{{ route('dashboard') }}" class="mx-4 mt-4 flex items-center gap-2 rounded-lg border border-line px-2 py-1.5 text-xs font-medium transition-colors hover:bg-surface-muted md:mx-6">
            <x-avatar :name="$client->name" size="xs" />
            <span class="min-w-0 grow truncate text-ink">{{ $client->name }}</span>
            <span class="shrink-0">Switch</span>
        </a>
    @endif

    <nav class="flex grow flex-col justify-between text-xs font-medium" aria-label="Main">
        <div @class(['pt-6' => ! $client, 'pt-4' => $client])>
            <ul class="space-y-2 md:px-2">
                @foreach ($mainItems as $item)
                    <li><x-sidebar.nav-item :item="$item" /></li>
                @endforeach
            </ul>

            @can('manage-clients')
                <p class="mt-6 px-6 text-xxs font-semibold tracking-wide text-ink-subtle uppercase md:px-8">Platform</p>
                <ul class="mt-2 space-y-2 md:px-2">
                    @foreach ($platformItems as $item)
                        <li><x-sidebar.nav-item :item="$item" /></li>
                    @endforeach
                </ul>
            @endcan
        </div>

        <div>
            <ul class="md:px-2">
                @foreach ($footerItems as $item)
                    <li><x-sidebar.nav-item :item="$item" /></li>
                @endforeach
            </ul>

            <hr class="mx-2 my-4 border-line">

            <div class="flex items-center gap-2 px-4 pb-6 md:px-6">
                <a href="{{ route('account.edit') }}" class="group flex min-w-0 items-center gap-2" title="Your account">
                    <x-avatar :name="$user->name" />
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-semibold text-ink group-hover:underline">{{ $user->name }}</span>
                        <span class="block truncate text-xs font-medium text-ink-muted">{{ $user->email }}</span>
                    </span>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="ms-auto">
                    @csrf
                    <x-button type="submit" variant="icon" title="Sign out">
                        <x-icon name="arrow-right-start-on-rectangle" class="size-4" />
                        <span class="sr-only">Sign out</span>
                    </x-button>
                </form>
            </div>
        </div>
    </nav>
</aside>
