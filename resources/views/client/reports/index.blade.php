<x-layouts.dashboard title="Reports · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading title="Reports" :subtitle="$client->name" icon="chart-bar" />
    </x-slot:leading>

    <div class="grid max-w-4xl grid-cols-1 gap-4 md:grid-cols-2">
        @foreach ($reports as $report)
            <x-card :title="$report->label()" :icon="$report->icon()">
                <p class="text-xs">{{ $report->description() }}</p>
                <x-button :href="route('client.reports.show', $report)" size="sm" class="mt-4">Open<span class="sr-only"> {{ $report->label() }}</span></x-button>
            </x-card>
        @endforeach
    </div>
</x-layouts.dashboard>
