<x-layouts.dashboard title="My tasks · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading title="My tasks" :subtitle="$client->name" icon="clipboard-document-check" />
    </x-slot:leading>

    @if ($count === 0)
        <x-card class="max-w-xl">
            <div class="flex flex-col items-center gap-2 py-8 text-center">
                <p class="text-sm font-medium text-ink">Nothing is assigned to you</p>
                <p class="text-xs">Cards assigned to you in {{ $client->name }} appear here. Open a card and use Assign to add someone.</p>
            </div>
        </x-card>
    @else
        <p class="mb-4 text-xs">{{ $count }} {{ Str::plural('card', $count) }} assigned to you in {{ $client->name }}.</p>

        <div class="grid max-w-5xl grid-cols-1 gap-4 md:grid-cols-2">
            @foreach ($groups as $label => $cards)
                <x-card :title="$label.' ('.$cards->count().')'" :icon="$label === 'No due date' ? 'clipboard-document-check' : 'calendar'">
                    <ul class="divide-y divide-line">
                        @foreach ($cards as $card)
                            <x-card-list-item :card="$card">
                                @if ($card->due_on)
                                    <x-chip :tone="$card->isOverdue($today) ? 'danger' : ($label === 'Due this week' ? 'warning' : 'neutral')">
                                        <x-icon name="calendar" class="size-3.5" />
                                        {{ $card->due_on->format('j M') }}
                                    </x-chip>
                                @endif
                            </x-card-list-item>
                        @endforeach
                    </ul>
                </x-card>
            @endforeach
        </div>
    @endif
</x-layouts.dashboard>
