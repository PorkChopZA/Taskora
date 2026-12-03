{{-- An invitation to a client that already has as many members as its plan allows (ADR-34). --}}
<x-layouts.guest title="No room to join">
    <h1 class="text-xl font-semibold text-ink">{{ $invitation->client->name }} has no room for another member</h1>
    <p class="mt-2 text-sm">Its plan allows no more members right now. Ask the person who invited you to make room or change the plan, then open this link again.</p>

    <div class="mt-6">
        <x-button :href="auth()->check() ? route('dashboard') : route('login')">
            {{ auth()->check() ? 'Go to your clients' : 'Go to sign in' }}
        </x-button>
    </div>
</x-layouts.guest>
