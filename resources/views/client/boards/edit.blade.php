<x-layouts.dashboard title="Board settings · {{ $board->name }}">
    <x-slot:leading>
        <x-page-heading :title="$board->name" :subtitle="$client->name" :icon="$board->icon->value" :icon-classes="$board->iconTileClasses()" />
    </x-slot:leading>

    @if (session('status'))
        <x-alert class="mb-4 max-w-xl">{{ session('status') }}</x-alert>
    @endif

    {{--
        Settings in tabs (ADR-4's <x-tabs>). Redirects after a change go to #admins, #access, #labels or #swimlanes, and
        resources/js/app.js opens the tab holding that address. A form sent back with errors opens its own tab.
    --}}
    @php
        $canManageLabels = auth()->user()->can('manageStructure', $board);
        $settingsTabs = ['Board details', 'Board administrators', 'Board access'];
        if ($canManageLabels) {
            $settingsTabs[] = 'Labels';
            $settingsTabs[] = 'Swimlanes';
        }
        $selectedTab = match (true) {
            $canManageLabels && $errors->swimlaneColours->any() => 4,
            $canManageLabels && $errors->label->any() => 3,
            $errors->has('member_id') => 2,
            $errors->has('user_id') => 1,
            default => 0,
        };
    @endphp

    <div class="max-w-xl">
        <x-tabs id="board-settings" label="Board settings" :tabs="$settingsTabs" :selected="$selectedTab" class="mb-4" data-board-settings-tabs />

        <x-tab-panel id="board-settings" :index="0" :selected="$selectedTab" class="outline-none">
            <x-card id="details" title="Board details" icon="folder">
                <form method="POST" action="{{ route('client.boards.update', ['board' => $board]) }}" class="flex flex-col gap-4">
                    @csrf
                    @method('PUT')
                    <x-form.field name="name" label="Name" :value="$board->name" maxlength="120" required autofocus />
                    <x-form.textarea name="description" label="Description (optional)" :value="$board->description" maxlength="2000" />
                    <div class="flex flex-col gap-1.5">
                        <label for="done_swimlane_id" class="text-xs font-medium text-ink">Done swimlane</label>
                        @php($selectedDone = $errors->any() ? old('done_swimlane_id', $board->done_swimlane_id) : $board->done_swimlane_id)
                        <select id="done_swimlane_id" name="done_swimlane_id" aria-describedby="done_swimlane_id-hint" class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                            <option value="" @selected($selectedDone === null || $selectedDone === '')>None</option>
                            @foreach ($swimlanes as $swimlane)
                                <option value="{{ $swimlane->id }}" @selected($selectedDone === $swimlane->id)>{{ $swimlane->name }}@if ($swimlane->isArchived()) (archived)@endif</option>
                            @endforeach
                        </select>
                        <p id="done_swimlane_id-hint" class="text-xs">Cards in this swimlane count as finished: they don't show on the Overview, My tasks or the Calendar.</p>
                        @error('done_swimlane_id')
                            <p class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                    <fieldset>
                        <legend class="mb-1.5 text-xs font-medium text-ink">Icon</legend>
                        <div class="grid grid-cols-6 gap-1.5 sm:grid-cols-9">
                            @foreach ($icons as $icon)
                                <label class="cursor-pointer" title="{{ $icon->label() }}">
                                    <input type="radio" name="icon" value="{{ $icon->value }}" class="peer sr-only" @checked(old('icon', $board->icon->value) === $icon->value)>
                                    <span class="flex h-9 items-center justify-center rounded-lg border border-line text-ink-muted transition-colors peer-checked:border-primary peer-checked:bg-primary/10 peer-checked:text-primary peer-focus-visible:ring-2 peer-focus-visible:ring-primary/20 hover:bg-surface-muted">
                                        <x-icon :name="$icon->value" class="size-5" />
                                        <span class="sr-only">{{ $icon->label() }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('icon')
                            <p class="mt-1.5 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </fieldset>
                    <fieldset>
                        <legend class="mb-1.5 text-xs font-medium text-ink">Icon colour</legend>
                        @php($selectedColour = old('colour', $board->colour?->value) ?? '')
                        <div class="flex flex-wrap gap-2">
                            <label class="cursor-pointer" title="Default">
                                <input type="radio" name="colour" value="" class="peer sr-only" @checked($selectedColour === '')>
                                <span class="flex size-8 items-center justify-center rounded-full ring-offset-2 peer-checked:ring-2 peer-checked:ring-ink peer-focus-visible:ring-2 peer-focus-visible:ring-primary/40">
                                    <span class="size-6 rounded-full bg-primary" aria-hidden="true"></span>
                                    <span class="sr-only">Default</span>
                                </span>
                            </label>
                            @foreach ($colours as $colour)
                                <label class="cursor-pointer" title="{{ $colour->label() }}">
                                    <input type="radio" name="colour" value="{{ $colour->value }}" class="peer sr-only" @checked($selectedColour === $colour->value)>
                                    <span class="flex size-8 items-center justify-center rounded-full ring-offset-2 peer-checked:ring-2 peer-checked:ring-ink peer-focus-visible:ring-2 peer-focus-visible:ring-primary/40">
                                        <span class="size-6 rounded-full {{ $colour->swatchClasses() }}" aria-hidden="true"></span>
                                        <span class="sr-only">{{ $colour->label() }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('colour')
                            <p class="mt-1.5 text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </fieldset>
                    <div class="flex items-center gap-2">
                        <x-button type="submit" variant="primary">Save changes</x-button>
                        <x-button :href="route('client.boards.show', ['board' => $board])">Cancel</x-button>
                    </div>
                </form>
            </x-card>
        </x-tab-panel>

        <x-tab-panel id="board-settings" :index="1" :selected="$selectedTab" class="outline-none">
            <x-card id="admins" title="Board administrators" icon="users">
                <p class="mb-4 text-xs">Board administrators change this board's settings, swimlanes and labels, and archive cards. {{ $client->name }}'s administrators administer every board. Making someone a board administrator gives them access to the board.</p>

                @if ($admins->isEmpty())
                    <p class="mb-4 text-sm">Nobody else administers this board.</p>
                @else
                    <ul class="mb-4 divide-y divide-line">
                        @foreach ($admins as $admin)
                            <li class="flex items-center gap-2 py-2 first:pt-0 last:pb-0">
                                <x-avatar :name="$admin->name" size="xs" />
                                <span class="min-w-0 grow truncate text-sm text-ink">{{ $admin->name }}@if ($admin->is(auth()->user())) (you)@endif</span>
                                @can('manageAdmins', $board)
                                    <form method="POST" action="{{ route('client.boards.admins.destroy', ['board' => $board, 'admin' => $admin]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" size="sm" class="text-danger">Remove<span class="sr-only"> {{ $admin->name }}</span></x-button>
                                    </form>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                @endif

                @can('manageAdmins', $board)
                    @if ($candidateAdmins->isNotEmpty())
                        <form method="POST" action="{{ route('client.boards.admins.store', ['board' => $board]) }}" class="flex flex-wrap items-end gap-2 border-t border-line pt-4">
                            @csrf
                            <div class="flex min-w-0 grow flex-col gap-1.5">
                                <label for="new-board-admin" class="text-xs font-medium text-ink">Add a board administrator</label>
                                <select id="new-board-admin" name="user_id" class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                    @foreach ($candidateAdmins as $member)
                                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <x-button type="submit" variant="primary">Add</x-button>
                        </form>
                    @endif
                    @error('user_id')
                        <p class="mt-2 text-xs text-danger">{{ $message }}</p>
                    @enderror
                @endcan
            </x-card>
        </x-tab-panel>

        <x-tab-panel id="board-settings" :index="2" :selected="$selectedTab" class="outline-none">
            <x-card id="access" title="Board access" icon="users">
                <p class="mb-4 text-xs">Only the people listed here, and {{ $client->name }}'s administrators, can see this board and work on its cards. Removing someone also unassigns them from its cards.</p>

                <ul class="mb-4 divide-y divide-line">
                    @foreach ($clientAdmins as $clientAdmin)
                        <li class="flex items-center gap-2 py-2 first:pt-0 last:pb-0">
                            <x-avatar :name="$clientAdmin->name" size="xs" />
                            <span class="min-w-0 grow truncate text-sm text-ink">{{ $clientAdmin->name }}@if ($clientAdmin->is(auth()->user())) (you)@endif</span>
                            <span class="text-xs">Client administrator</span>
                        </li>
                    @endforeach
                    @foreach ($boardMembers->reject(fn ($boardMember) => $clientAdmins->contains('id', $boardMember->id)) as $boardMember)
                        <li class="flex items-center gap-2 py-2 first:pt-0 last:pb-0">
                            <x-avatar :name="$boardMember->name" size="xs" />
                            <span class="min-w-0 grow truncate text-sm text-ink">{{ $boardMember->name }}@if ($boardMember->is(auth()->user())) (you)@endif</span>
                            @can('manageMembers', $board)
                                <form method="POST" action="{{ route('client.boards.members.destroy', ['board' => $board, 'member' => $boardMember]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-button type="submit" size="sm" class="text-danger">Remove<span class="sr-only"> access for {{ $boardMember->name }}</span></x-button>
                                </form>
                            @endcan
                        </li>
                    @endforeach
                </ul>

                @can('manageMembers', $board)
                    @if ($candidateMembers->isNotEmpty())
                        <form method="POST" action="{{ route('client.boards.members.store', ['board' => $board]) }}" class="flex flex-wrap items-end gap-2 border-t border-line pt-4">
                            @csrf
                            <div class="flex min-w-0 grow flex-col gap-1.5">
                                <label for="new-board-member" class="text-xs font-medium text-ink">Give a member access</label>
                                <select id="new-board-member" name="user_id" class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                    @foreach ($candidateMembers as $member)
                                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <x-button type="submit" variant="primary">Add</x-button>
                        </form>
                    @endif
                    @error('member_id')
                        <p class="mt-2 text-xs text-danger">{{ $message }}</p>
                    @enderror
                @endcan
            </x-card>
        </x-tab-panel>

        @if ($canManageLabels)
            <x-tab-panel id="board-settings" :index="3" :selected="$selectedTab" class="outline-none">
                <x-card id="labels" title="Labels" icon="check-badge">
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
            </x-tab-panel>

            <x-tab-panel id="board-settings" :index="4" :selected="$selectedTab" class="outline-none">
                <x-card id="swimlanes" title="Swimlanes" icon="paint-brush">
                    <p class="mb-4 text-xs">Give a swimlane's header a colour so it stands out on the board. Default keeps the plain header.</p>

                    @php($activeSwimlanes = $swimlanes->reject(fn ($swimlane): bool => $swimlane->isArchived()))
                    @if ($activeSwimlanes->isEmpty())
                        <p class="text-sm">This board has no swimlanes.</p>
                    @else
                        <form method="POST" action="{{ route('client.boards.swimlane-colours.update', ['board' => $board]) }}" class="flex flex-col gap-4">
                            @csrf
                            @method('PUT')
                            <ul class="flex flex-col divide-y divide-line">
                                @foreach ($activeSwimlanes as $swimlane)
                                    @php($selectedLaneColour = old("colours.{$swimlane->id}", $swimlane->colour?->value) ?? '')
                                    <li class="py-3 first:pt-0 last:pb-0">
                                        <fieldset>
                                            <legend class="mb-1.5 flex items-center gap-2 text-sm text-ink">
                                                <span @class(['rounded-md px-2 py-0.5 font-medium', $swimlane->colour?->chipClasses() ?? 'bg-surface-muted'])>{{ $swimlane->name }}</span>
                                            </legend>
                                            <div class="flex flex-wrap gap-2">
                                                <label class="cursor-pointer" title="Default">
                                                    <input type="radio" name="colours[{{ $swimlane->id }}]" value="" class="peer sr-only" @checked($selectedLaneColour === '')>
                                                    <span class="flex size-8 items-center justify-center rounded-full ring-offset-2 peer-checked:ring-2 peer-checked:ring-ink peer-focus-visible:ring-2 peer-focus-visible:ring-primary/40">
                                                        <span class="size-6 rounded-full border border-line bg-surface-muted" aria-hidden="true"></span>
                                                        <span class="sr-only">Default</span>
                                                    </span>
                                                </label>
                                                @foreach ($colours as $colour)
                                                    <label class="cursor-pointer" title="{{ $colour->label() }}">
                                                        <input type="radio" name="colours[{{ $swimlane->id }}]" value="{{ $colour->value }}" class="peer sr-only" @checked($selectedLaneColour === $colour->value)>
                                                        <span class="flex size-8 items-center justify-center rounded-full ring-offset-2 peer-checked:ring-2 peer-checked:ring-ink peer-focus-visible:ring-2 peer-focus-visible:ring-primary/40">
                                                            <span class="size-6 rounded-full {{ $colour->swatchClasses() }}" aria-hidden="true"></span>
                                                            <span class="sr-only">{{ $colour->label() }}</span>
                                                        </span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </fieldset>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($errors->swimlaneColours->any())
                                <p class="text-xs text-danger">{{ $errors->swimlaneColours->first() }}</p>
                            @endif
                            <div>
                                <x-button type="submit" variant="primary">Save colours</x-button>
                            </div>
                        </form>
                    @endif
                </x-card>
            </x-tab-panel>
        @endif
    </div>
</x-layouts.dashboard>
