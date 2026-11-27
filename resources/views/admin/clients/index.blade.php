<x-layouts.dashboard title="Clients">
    <x-slot:leading>
        <x-page-heading title="Clients" subtitle="Platform administration" icon="building-storefront" />
    </x-slot:leading>

    <x-slot:actions>
        <x-button variant="primary" :href="route('admin.clients.create')">
            <x-icon name="plus" class="size-4" />
            New client
        </x-button>
    </x-slot:actions>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <x-card>
        @if ($clients->isEmpty())
            <div class="flex flex-col items-center gap-3 py-10 text-center">
                <p class="text-sm font-medium text-ink">No clients yet</p>
                <p class="text-xs">Create a client, then invite its administrator.</p>
                <x-button variant="primary" :href="route('admin.clients.create')" class="md:hidden">
                    <x-icon name="plus" class="size-4" />
                    New client
                </x-button>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-left text-sm">
                    <thead class="bg-surface-muted text-xs font-medium">
                        <tr>
                            <th scope="col" class="rounded-s-lg px-3 py-2">Client</th>
                            <th scope="col" class="px-3 py-2">Status</th>
                            <th scope="col" class="px-3 py-2">Created</th>
                            <th scope="col" class="rounded-e-lg px-3 py-2"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($clients as $client)
                            <tr class="transition-colors duration-150 hover:bg-surface-muted">
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-2">
                                        <x-avatar :name="$client->name" />
                                        <div class="min-w-0">
                                            <p class="truncate font-medium text-ink">{{ $client->name }}</p>
                                            <p class="truncate text-xs">/{{ $client->slug }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-3">
                                    @if ($client->isSuspended())
                                        <x-chip tone="danger">Suspended</x-chip>
                                    @else
                                        <x-chip tone="success">Active</x-chip>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-xs"><x-time :at="$client->created_at" format="j M Y" /></td>
                                <td class="px-3 py-3 text-right">
                                    <a href="{{ route('admin.clients.edit', $client) }}" class="text-xs font-medium text-primary hover:underline">
                                        Edit<span class="sr-only"> {{ $client->name }}</span>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    @if ($clients->hasPages())
        <div class="mt-4">{{ $clients->links() }}</div>
    @endif
</x-layouts.dashboard>
