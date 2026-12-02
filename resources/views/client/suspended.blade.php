<x-layouts.guest title="Client suspended">
    <h1 class="text-xl font-semibold text-ink">{{ $client->name }} is suspended</h1>
    <p class="mt-2 text-sm">This client's pages are unavailable for now. Nothing has been deleted. Contact the i2wT team if you think this is a mistake.</p>

    <div class="mt-6 flex flex-wrap gap-2">
        <x-button variant="primary" :href="route('client.support.index', ['client' => $client])">Ask for support</x-button>
        <x-button :href="route('dashboard')">Your other clients</x-button>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-button type="submit">Sign out</x-button>
        </form>
    </div>
</x-layouts.guest>
