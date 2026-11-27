<x-layouts.dashboard title="Rename {{ $board->name }}">
    <x-slot:leading>
        <x-page-heading :title="$board->name" :subtitle="$client->name" icon="folder" />
    </x-slot:leading>

    <x-card title="Board details" icon="folder" class="max-w-xl">
        <form method="POST" action="{{ route('client.boards.update', ['board' => $board]) }}" class="flex flex-col gap-4">
            @csrf
            @method('PUT')
            <x-form.field name="name" label="Name" :value="$board->name" maxlength="120" required autofocus />
            <x-form.textarea name="description" label="Description (optional)" :value="$board->description" maxlength="2000" />
            <div class="flex items-center gap-2">
                <x-button type="submit" variant="primary">Save changes</x-button>
                <x-button :href="route('client.boards.show', ['board' => $board])">Cancel</x-button>
            </div>
        </form>
    </x-card>
</x-layouts.dashboard>
