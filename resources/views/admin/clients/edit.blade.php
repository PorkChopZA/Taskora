<x-layouts.dashboard :title="$client->name">
    <x-slot:leading>
        <x-page-heading :title="$client->name" subtitle="Platform administration" icon="building-storefront" />
    </x-slot:leading>

    <x-slot:actions>
        <x-button :href="route('admin.clients.index')">All clients</x-button>
    </x-slot:actions>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <div class="flex max-w-xl flex-col gap-4">
        <x-card title="Client details" icon="building-storefront">
            <form method="POST" action="{{ route('admin.clients.update', $client) }}" class="flex flex-col gap-4">
                @csrf
                @method('PUT')

                @include('admin.clients.form', ['client' => $client])

                <div>
                    <x-button type="submit" variant="primary">Save changes</x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Status" icon="shield-check">
            @if ($client->isSuspended())
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="space-y-1">
                        <x-chip tone="danger">Suspended</x-chip>
                        <p class="text-xs">Suspended on {{ $client->suspended_at->format('j M Y, H:i') }} UTC. Its members can't open any of its pages.</p>
                    </div>
                    <form method="POST" action="{{ route('admin.clients.suspension.destroy', $client) }}">
                        @csrf
                        @method('DELETE')
                        <x-button type="submit">Restore client</x-button>
                    </form>
                </div>
            @else
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="space-y-1">
                        <x-chip tone="success">Active</x-chip>
                        <p class="text-xs">Suspending a client stops its members from opening any of its pages. Nothing is deleted.</p>
                    </div>
                    <form method="POST" action="{{ route('admin.clients.suspension.store', $client) }}">
                        @csrf
                        <x-button type="submit" class="text-danger">Suspend client</x-button>
                    </form>
                </div>
            @endif
        </x-card>
    </div>
</x-layouts.dashboard>
