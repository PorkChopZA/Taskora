@props(['title' => null])

<x-layouts.app :title="$title" class="flex items-center justify-center px-4 py-16">
    <main class="w-full max-w-sm">
        <p class="mb-8 text-center text-2xl font-semibold tracking-tight">{{ config('app.name') }}</p>

        <div class="rounded-2xl border border-zinc-200 bg-white px-6 py-8 shadow-sm">
            {{ $slot }}
        </div>
    </main>
</x-layouts.app>
