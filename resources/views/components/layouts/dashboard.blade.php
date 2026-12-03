{{--
    Signed-in shell (dashboard-ui theme, ADR-4): white sidebar on the left, a top bar and the page
    content on the right. Below the md breakpoint the sidebar is a drawer over a backdrop.
    Slots: $leading (left of the top bar) and $actions (right of the top bar). On phones the menu button
    comes first and the leading content fills the rest of the bar.
--}}
@props(['title' => null])

<x-layouts.app :title="$title" class="bg-white">
    <x-sidebar.nav />

    <div data-sidebar-backdrop class="fixed inset-0 z-30 hidden bg-black/60 data-open:block md:hidden" data-sidebar-close></div>

    <div class="md:pl-sidebar">
        <div class="mx-auto w-full max-w-[1440px]">
            <header class="flex h-nav items-center justify-between gap-4 p-4 md:p-6">
                <div class="flex min-w-0 grow items-center gap-2 md:grow-0">
                    {{ $leading ?? '' }}
                </div>

                <div class="hidden items-center gap-2 md:flex">
                    {{ $actions ?? '' }}
                </div>

                <x-button
                    variant="icon"
                    class="order-first md:hidden"
                    data-sidebar-open
                    aria-controls="app-sidebar"
                    aria-expanded="false"
                >
                    <x-icon name="bars-3" class="size-4" />
                    <span class="sr-only">Open menu</span>
                </x-button>
            </header>

            <hr class="mx-2 border-line">

            <main class="p-4 md:p-6">
                @if (request()->routeIs('client.*') && ! request()->routeIs('client.plan.*'))
                    <x-plan-banner :client="request()->route('client')" />
                @endif
                {{ $slot }}
            </main>

            {{-- Card drawers opened without leaving the page go here (app.js). --}}
            @if (request()->routeIs('client.*'))
                <div data-card-panel-root data-card-panel-base="{{ route('client.home') }}/cards"></div>
            @endif
        </div>
    </div>
</x-layouts.app>
