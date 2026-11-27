<x-layouts.dashboard title="Board settings · {{ $board->name }}">
    <x-slot:leading>
        <x-page-heading :title="$board->name" :subtitle="$client->name" icon="folder" />
    </x-slot:leading>

    @if (session('status'))
        <x-alert class="mb-4 max-w-xl">{{ session('status') }}</x-alert>
    @endif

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

    <x-card id="labels" title="Labels" icon="check-badge" class="mt-4 max-w-xl">
        <p class="mb-4 text-xs">Labels belong to this board. Deleting one takes it off every card.</p>

        @if ($labels->isNotEmpty())
            <ul class="mb-4 flex flex-col gap-3">
                @foreach ($labels as $label)
                    <li class="flex flex-wrap items-center gap-2">
                        <form method="POST" action="{{ route('client.boards.labels.update', ['board' => $board, 'label' => $label]) }}" class="flex min-w-0 grow flex-wrap items-center gap-2">
                            @csrf
                            @method('PATCH')
                            <span class="size-3 shrink-0 rounded-full {{ $label->colour->swatchClasses() }}" aria-hidden="true"></span>
                            <label for="label-name-{{ $label->id }}" class="sr-only">Name of {{ $label->name }}</label>
                            <input id="label-name-{{ $label->id }}" name="name" value="{{ $label->name }}" maxlength="40" required class="h-9 min-w-0 grow rounded-lg border border-line px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                            <label for="label-colour-{{ $label->id }}" class="sr-only">Colour of {{ $label->name }}</label>
                            <select id="label-colour-{{ $label->id }}" name="colour" class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                @foreach ($colours as $colour)
                                    <option value="{{ $colour->value }}" @selected($label->colour === $colour)>{{ $colour->label() }}</option>
                                @endforeach
                            </select>
                            <x-button type="submit" size="sm">Save<span class="sr-only"> {{ $label->name }}</span></x-button>
                        </form>
                        <form method="POST" action="{{ route('client.boards.labels.destroy', ['board' => $board, 'label' => $label]) }}">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" size="sm" class="text-danger">Delete<span class="sr-only"> {{ $label->name }}</span></x-button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ route('client.boards.labels.store', ['board' => $board]) }}" class="flex flex-wrap items-end gap-2 border-t border-line pt-4">
            @csrf
            <div class="flex min-w-0 grow flex-col gap-1.5">
                <label for="new-label-name" class="text-xs font-medium text-ink">New label</label>
                <input id="new-label-name" name="name" maxlength="40" required value="{{ $errors->label->any() ? old('name') : '' }}" class="h-9 rounded-lg border border-line px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="new-label-colour" class="text-xs font-medium text-ink">Colour</label>
                <select id="new-label-colour" name="colour" class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                    @foreach ($colours as $colour)
                        <option value="{{ $colour->value }}" @selected(old('colour') === $colour->value)>{{ $colour->label() }}</option>
                    @endforeach
                </select>
            </div>
            <x-button type="submit" variant="primary">Add label</x-button>
        </form>
        @if ($errors->label->any())
            <p class="mt-2 text-xs text-danger">{{ $errors->label->first() }}</p>
        @endif
    </x-card>
</x-layouts.dashboard>
