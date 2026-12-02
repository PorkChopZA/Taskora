<x-layouts.dashboard title="#{{ $ticket->number }} · Support">
    <x-slot:leading>
        <x-page-heading :title="'#'.$ticket->number.' '.$ticket->subject" :subtitle="$ticket->client->name.' · Support'" icon="lifebuoy" />
    </x-slot:leading>

    <x-slot:actions>
        <x-button :href="route('admin.support.index')">All tickets</x-button>
    </x-slot:actions>

    @php
        $selectClasses = 'h-9 w-full rounded-lg border border-line bg-white px-2 text-xs text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20';
    @endphp

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <div class="grid gap-4 lg:grid-cols-[1fr_300px] lg:items-start">
        <div class="flex flex-col gap-4">
            <x-card>
                <x-support-timeline :timeline="$timeline" for-admin />
            </x-card>

            <x-card title="Reply" icon="chat-bubble-left-right" id="reply">
                <form method="POST" action="{{ route('admin.support.comment', $ticket) }}" class="flex flex-col gap-3">
                    @csrf
                    <x-form.textarea name="body" label="Message" rows="4" maxlength="{{ App\Models\SupportTicketMessage::BODY_MAX }}" required
                        :hint="$ticket->isCompleted() ? 'This ticket is completed: only internal notes can be added. Move it back to In progress to reply.' : 'A reply is emailed to '.($ticket->opener?->name ?? 'the person who opened the ticket').'. An internal note is seen only by platform administrators.'" />
                    <div class="flex flex-wrap gap-2">
                        @unless ($ticket->isCompleted())
                            <x-button type="submit" variant="primary">Send reply</x-button>
                        @endunless
                        <x-button type="submit" name="internal" value="1">
                            <x-icon name="shield-check" class="size-4" />
                            Add internal note
                        </x-button>
                    </div>
                </form>
            </x-card>
        </div>

        <div class="flex flex-col gap-4">
            <x-card title="Stage" icon="flag">
                <div class="flex flex-wrap gap-2">
                    @foreach ($statuses as $status)
                        <form method="POST" action="{{ route('admin.support.status', $ticket) }}">
                            @csrf
                            <input type="hidden" name="status" value="{{ $status->value }}">
                            <x-button type="submit" size="sm" :variant="$ticket->status === $status ? 'primary' : 'outline'" :disabled="$ticket->status === $status" :aria-pressed="$ticket->status === $status ? 'true' : 'false'">
                                {{ $status->label() }}
                            </x-button>
                        </form>
                    @endforeach
                </div>
                <p class="mt-2 text-xs">The person who opened the ticket is emailed when its stage changes.</p>
            </x-card>

            <x-card title="Assigned to" icon="users">
                <form method="POST" action="{{ route('admin.support.assign', $ticket) }}" class="flex gap-2">
                    @csrf
                    <label for="assignee" class="sr-only">Assigned to</label>
                    <select id="assignee" name="assignee" class="{{ $selectClasses }}">
                        <option value="">Nobody</option>
                        @foreach ($admins as $admin)
                            <option value="{{ $admin->id }}" @selected($ticket->assigned_to === $admin->id)>{{ $admin->name }}{{ $admin->is(auth()->user()) ? ' (you)' : '' }}</option>
                        @endforeach
                    </select>
                    <x-button type="submit" size="sm" class="h-9">Save</x-button>
                </form>
                @error('assignee')
                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                @enderror
            </x-card>

            <x-card title="Details" icon="document-text">
                <form method="POST" action="{{ route('admin.support.classify', $ticket) }}" class="flex flex-col gap-3">
                    @csrf
                    @method('PATCH')
                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                        Category
                        <select name="category" class="{{ $selectClasses }}">
                            @foreach ($categories as $category)
                                <option value="{{ $category->value }}" @selected($ticket->category === $category)>{{ $category->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                        Priority
                        <select name="priority" class="{{ $selectClasses }}">
                            @foreach ($priorities as $priority)
                                <option value="{{ $priority->value }}" @selected($ticket->priority === $priority)>{{ $priority->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-button type="submit" size="sm" class="self-start">Save</x-button>
                </form>

                <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-3 gap-y-2 border-t border-line pt-3 text-xs">
                    <dt>Client</dt>
                    <dd class="text-ink">{{ $ticket->client->name }}@if ($ticket->client->isSuspended()) <x-chip tone="danger">Suspended</x-chip>@endif</dd>
                    <dt>Opened by</dt>
                    <dd class="text-ink">{{ $ticket->opener?->name ?? 'A former member' }}</dd>
                    <dt>Opened</dt>
                    <dd class="text-ink"><x-time :at="$ticket->created_at" /></dd>
                    @if ($ticket->completed_at)
                        <dt>Completed</dt>
                        <dd class="text-ink"><x-time :at="$ticket->completed_at" /></dd>
                    @endif
                </dl>
            </x-card>
        </div>
    </div>
</x-layouts.dashboard>
