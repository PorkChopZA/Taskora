@props(['title' => null])

<x-layouts.app :title="$title" class="flex items-center justify-center bg-surface-muted px-4 py-16">
    <main class="w-full max-w-sm">
        <a href="{{ url('/') }}" class="mb-8 flex items-center justify-center gap-2">
            <x-brand-mark />
            <p class="text-sm font-bold text-ink">{{ config('app.name') }}</p>
        </a>

        <div class="rounded-card border border-line bg-white px-6 py-8">
            {{ $slot }}
        </div>
    </main>
</x-layouts.app>
