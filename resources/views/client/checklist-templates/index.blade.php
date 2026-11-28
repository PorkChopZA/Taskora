<x-layouts.dashboard title="Checklist templates · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading title="Checklist templates" :subtitle="$client->name" icon="clipboard-document-check" />
    </x-slot:leading>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <div class="grid gap-4 lg:grid-cols-[1fr_360px] lg:items-start">
        <x-card title="Templates" icon="clipboard-document-check">
            <p class="mb-4 text-xs">Everyone can add these to a card's checklist on any of {{ $client->name }}'s boards, from the card's Checklist tab. The items are copied, so changing a template later doesn't change cards that already used it.</p>

            @if ($templates->isEmpty())
                <p class="text-sm">No templates yet.</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($templates as $template)
                        <li class="flex items-center justify-between gap-2 py-2.5 first:pt-0 last:pb-0">
                            <a href="{{ route('client.checklist-templates.edit', ['checklistTemplate' => $template]) }}" class="group min-w-0">
                                <span class="block truncate text-sm text-ink group-hover:underline">{{ $template->name }}</span>
                                <span class="block text-xs">{{ $template->items_count }} {{ Str::plural('item', $template->items_count) }}</span>
                            </a>
                            <form method="POST" action="{{ route('client.checklist-templates.destroy', ['checklistTemplate' => $template]) }}">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" size="sm" class="text-danger">Delete<span class="sr-only"> {{ $template->name }}</span></x-button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <x-card title="New template" icon="plus">
            <form method="POST" action="{{ route('client.checklist-templates.store') }}" class="flex flex-col gap-4">
                @csrf
                <x-form.field name="name" label="Name" :maxlength="App\Models\ChecklistTemplate::NAME_MAX_LENGTH" required />
                <div class="flex flex-col gap-1.5">
                    <x-form.textarea name="items" label="Items, one per line" rows="8" hint="Up to {{ App\Models\ChecklistTemplate::MAX_ITEMS }} items." required />
                    @include('client.checklist-templates.items-error')
                </div>
                <x-button type="submit" variant="primary">Create template</x-button>
            </form>
        </x-card>
    </div>
</x-layouts.dashboard>
