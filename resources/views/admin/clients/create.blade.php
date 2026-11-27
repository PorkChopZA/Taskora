<x-layouts.dashboard title="New client">
    <x-slot:leading>
        <x-page-heading title="New client" subtitle="Platform administration" icon="building-storefront" />
    </x-slot:leading>

    <x-card title="Client details" icon="building-storefront" class="max-w-xl">
        <form method="POST" action="{{ route('admin.clients.store') }}" class="flex flex-col gap-4">
            @csrf

            @include('admin.clients.form', ['client' => $client])

            <div class="flex items-center gap-2">
                <x-button type="submit" variant="primary">Create client</x-button>
                <x-button :href="route('admin.clients.index')">Cancel</x-button>
            </div>
        </form>
    </x-card>
</x-layouts.dashboard>
