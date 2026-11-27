<x-layouts.guest title="Invitation not valid">
    <h1 class="text-xl font-semibold text-ink">This invitation is no longer valid</h1>
    <p class="mt-2 text-sm">It may have been used already, replaced by a newer invitation, cancelled, or it expired. Ask the person who invited you to send a new one.</p>

    <div class="mt-6">
        <x-button :href="auth()->check() ? route('dashboard') : route('login')">
            {{ auth()->check() ? 'Go to your clients' : 'Go to sign in' }}
        </x-button>
    </div>
</x-layouts.guest>
