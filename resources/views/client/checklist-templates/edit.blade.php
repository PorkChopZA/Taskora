<x-layouts.dashboard title="{{ $template->name }} · Checklist templates · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading :title="$template->name" subtitle="Checklist template" icon="clipboard-document-check" />
    </x-slot:leading>

    <x-card title="Template" icon="clipboard-document-check" class="max-w-xl">
        <form method="POST" action="{{ route('client.checklist-templates.update', ['checklistTemplate' => $template]) }}" class="flex flex-col gap-4">
            @csrf
            @method('PUT')
            <x-form.field name="name" label="Name" :value="$template->name" :maxlength="App\Models\ChecklistTemplate::NAME_MAX_LENGTH" required autofocus />
            <div class="flex flex-col gap-1.5">
                <x-form.textarea name="items" label="Items, one per line" rows="12" :value="$items" hint="Up to {{ App\Models\ChecklistTemplate::MAX_ITEMS }} items. Cards that already used this template keep their own copy." required />
                @include('client.checklist-templates.items-error')
            </div>
            <div class="flex items-center gap-2">
                <x-button type="submit" variant="primary">Save template</x-button>
                <x-button :href="route('client.checklist-templates.index')">Cancel</x-button>
            </div>
        </form>
    </x-card>
</x-layouts.dashboard>
