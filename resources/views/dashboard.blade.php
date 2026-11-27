<x-layouts.app title="Dashboard">
    <header class="border-b border-zinc-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-4">
            <p class="text-lg font-semibold tracking-tight">{{ config('app.name') }}</p>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-zinc-100">
                    Sign out
                </button>
            </form>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-10">
        <h1 class="text-xl font-semibold">Welcome, {{ auth()->user()->name }}</h1>
        <p class="mt-1 text-sm text-zinc-500">You're signed in. Taskora's features will appear here.</p>
    </main>
</x-layouts.app>
