{{-- A page the client's plan doesn't include (ADR-33). Administrators get a link to the Plan page. --}}
<x-layouts.dashboard title="{{ $title }} · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading :title="$title" :subtitle="$client->name" :icon="$icon" />
    </x-slot:leading>

    <x-card class="max-w-xl">
        <div class="flex flex-col items-center gap-2 py-8 text-center" data-plan-required>
            <p class="text-sm font-medium text-ink">Not on your plan</p>
            <p class="text-xs">{{ $message }}</p>
            @can('manage-members', $client)
                <x-button :href="route('client.plan.show')" variant="primary" size="sm" class="mt-2">See plans</x-button>
            @else
                <p class="text-xs">Ask an administrator of {{ $client->name }} to change the plan.</p>
            @endcan
        </div>
    </x-card>
</x-layouts.dashboard>
