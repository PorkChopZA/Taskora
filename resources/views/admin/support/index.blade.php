<x-layouts.dashboard title="Support">
    <x-slot:leading>
        <x-page-heading title="Support" subtitle="Platform administration" icon="lifebuoy" />
    </x-slot:leading>

    @php
        $stageLabels = ['open' => 'Open', 'new' => 'New', 'viewed' => 'Viewed', 'in_progress' => 'In progress', 'completed' => 'Completed', 'all' => 'All'];
        $selectClasses = 'h-9 rounded-lg border border-line bg-white px-2 text-xs text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20';
    @endphp

    <x-card>
        <nav class="flex flex-wrap gap-1 rounded-lg bg-surface-muted p-1 text-xs font-medium" aria-label="Ticket stages">
            @foreach ($stageLabels as $key => $label)
                <a
                    href="{{ route('admin.support.index', array_filter(['status' => $key, 'assigned' => $assigned, 'category' => $category?->value, 'priority' => $priority?->value])) }}"
                    @class([
                        'grow rounded-lg border px-2 py-1.5 text-center transition-colors duration-200',
                        'border-line bg-white text-ink' => $filter === $key,
                        'border-transparent hover:text-ink' => $filter !== $key,
                    ])
                    @if ($filter === $key) aria-current="page" @endif
                >
                    {{ $label }} ({{ $counts[$key] }})
                </a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('admin.support.index') }}" class="mt-3 flex flex-wrap items-end gap-2" data-support-filters>
            <input type="hidden" name="status" value="{{ $filter }}">
            <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                Assigned
                <select name="assigned" class="{{ $selectClasses }}">
                    <option value="anyone" @selected($assigned === 'anyone')>Anyone</option>
                    <option value="mine" @selected($assigned === 'mine')>Me</option>
                    <option value="unassigned" @selected($assigned === 'unassigned')>Nobody</option>
                </select>
            </label>
            <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                Category
                <select name="category" class="{{ $selectClasses }}">
                    <option value="">Any</option>
                    @foreach ($categories as $option)
                        <option value="{{ $option->value }}" @selected($category === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                Priority
                <select name="priority" class="{{ $selectClasses }}">
                    <option value="">Any</option>
                    @foreach ($priorities as $option)
                        <option value="{{ $option->value }}" @selected($priority === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </label>
            <x-button type="submit" size="sm" class="h-9">Filter</x-button>
        </form>

        @if ($tickets->isEmpty())
            <div class="flex flex-col items-center gap-2 py-10 text-center">
                <p class="text-sm font-medium text-ink">No tickets here</p>
                <p class="text-xs">Tickets that clients open show up here, Urgent and High first.</p>
            </div>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm" data-support-tickets>
                    <thead class="bg-surface-muted text-xs font-medium">
                        <tr>
                            <th scope="col" class="rounded-s-lg px-3 py-2">Ticket</th>
                            <th scope="col" class="px-3 py-2">Client</th>
                            <th scope="col" class="px-3 py-2">Stage</th>
                            <th scope="col" class="px-3 py-2">Priority</th>
                            <th scope="col" class="px-3 py-2">Assigned</th>
                            <th scope="col" class="rounded-e-lg px-3 py-2">Last activity</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($tickets as $ticket)
                            <tr class="transition-colors duration-150 hover:bg-surface-muted">
                                <td class="px-3 py-3">
                                    <a href="{{ route('admin.support.show', $ticket) }}" class="font-medium text-ink hover:underline">
                                        <span class="text-xs text-ink-subtle">#{{ $ticket->number }}</span> {{ $ticket->subject }}
                                    </a>
                                    @if ($ticket->admin_unread)
                                        <span class="ms-1 inline-block size-2 rounded-full bg-primary align-middle" title="New reply from the client"></span>
                                        <span class="sr-only">(new reply)</span>
                                    @endif
                                    <p class="text-xs">{{ $ticket->category->label() }} · {{ $ticket->opener?->name ?? 'A former member' }}</p>
                                </td>
                                <td class="px-3 py-3 text-xs">{{ $ticket->client->name }}</td>
                                <td class="px-3 py-3"><x-chip :tone="$ticket->status->tone()">{{ $ticket->status->label() }}</x-chip></td>
                                <td class="px-3 py-3"><x-chip :tone="$ticket->priority->tone()">{{ $ticket->priority->label() }}</x-chip></td>
                                <td class="px-3 py-3 text-xs">{{ $ticket->assignee?->name ?? 'Nobody' }}</td>
                                <td class="px-3 py-3 text-xs"><x-time :at="$ticket->last_activity_at" relative /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $tickets->links() }}</div>
        @endif
    </x-card>
</x-layouts.dashboard>
