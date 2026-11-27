{{--
    App navigation (ADR-4). Items without a route are planned screens: they render as dimmed text
    until their page exists. The Platform section is shown only to platform administrators (ADR-6).
    The bottom block shows the signed-in user and the sign-out button.
--}}
@php
    $mainItems = [
        ['label' => 'Dashboard', 'icon' => 'squares-2x2', 'route' => 'dashboard'],
        ['label' => 'My tasks', 'icon' => 'clipboard-document-check', 'route' => null],
        ['label' => 'Projects', 'icon' => 'folder', 'route' => null],
        ['label' => 'Calendar', 'icon' => 'calendar', 'route' => null],
        ['label' => 'Teams', 'icon' => 'user-group', 'route' => null],
        ['label' => 'Reports', 'icon' => 'chart-bar', 'route' => null],
    ];

    $footerItems = [
        ['label' => 'Settings', 'icon' => 'cog-6-tooth', 'route' => null],
        ['label' => 'Support', 'icon' => 'lifebuoy', 'route' => null],
    ];

    $platformItems = [
        ['label' => 'Clients', 'icon' => 'building-storefront', 'route' => 'admin.clients.index', 'active' => 'admin.clients.*'],
    ];

    $user = auth()->user();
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
                <span class="block text-xs font-medium text-ink-muted">Task management</span>
            </span>
        </a>

        <x-button variant="icon" class="ms-auto md:hidden" data-sidebar-close>
            <x-icon name="x-mark" class="size-4" />
            <span class="sr-only">Close menu</span>
        </x-button>
    </div>

    <hr class="mx-2 border-line">

    <nav class="flex grow flex-col justify-between text-xs font-medium" aria-label="Main">
        <div class="pt-6">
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
                <x-avatar :name="$user->name" />
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-ink">{{ $user->name }}</p>
                    <p class="truncate text-xs font-medium text-ink-muted">{{ $user->email }}</p>
                </div>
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
