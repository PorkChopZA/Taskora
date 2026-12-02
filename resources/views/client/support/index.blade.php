<x-layouts.dashboard title="Support · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading title="Support" :subtitle="$client->name" icon="lifebuoy" />
    </x-slot:leading>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <div class="grid gap-4 lg:grid-cols-[1fr_360px] lg:items-start">
        <x-card :title="$seesEveryTicket ? 'Tickets from '.$client->name : 'Your tickets'" icon="chat-bubble-left-right">
            <nav class="mb-3 flex rounded-lg bg-surface-muted p-1 text-xs font-medium" aria-label="Ticket stages">
                @foreach (['open' => 'Open', 'completed' => 'Completed'] as $key => $label)
                    <a
                        href="{{ route('client.support.index', ['tab' => $key]) }}"
                        @class([
                            'w-full rounded-lg border px-2 py-1.5 text-center transition-colors duration-200',
                            'border-line bg-white text-ink' => $tab === $key,
                            'border-transparent hover:text-ink' => $tab !== $key,
                        ])
                        @if ($tab === $key) aria-current="page" @endif
                    >
                        {{ $label }} ({{ $counts[$key] }})
                    </a>
                @endforeach
            </nav>

            @if ($tickets->isEmpty())
                <div class="flex flex-col items-center gap-2 py-10 text-center">
                    <p class="text-sm font-medium text-ink">{{ $tab === 'open' ? 'No open tickets' : 'No completed tickets' }}</p>
                    <p class="text-xs">{{ $tab === 'open' ? 'Need help? Open a ticket and the support team will reply here and by email.' : 'Completed tickets are kept for 12 months.' }}</p>
                </div>
            @else
                <ul class="divide-y divide-line" data-support-tickets>
                    @foreach ($tickets as $ticket)
                        <li>
                            <a href="{{ route('client.support.show', ['supportTicket' => $ticket]) }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg px-2 py-3 transition-colors hover:bg-surface-muted">
                                <span class="text-xs font-medium text-ink-subtle">#{{ $ticket->number }}</span>
                                <span class="min-w-0 grow truncate text-sm font-medium text-ink">
                                    {{ $ticket->subject }}
                                    @if ($ticket->hasUnseenChangesFor(auth()->user()))
                                        <span class="ms-1 inline-block size-2 rounded-full bg-primary align-middle" title="Changed since you last looked"></span>
                                        <span class="sr-only">(changed since you last looked)</span>
                                    @endif
                                </span>
                                <x-chip :tone="$ticket->status->tone()">{{ $ticket->status->label() }}</x-chip>
                                <span class="w-full text-xs">
                                    {{ $ticket->category->label() }}
                                    @if ($seesEveryTicket)
                                        · {{ $ticket->opener?->name ?? 'A former member' }}
                                    @endif
                                    · <x-time :at="$ticket->last_activity_at" relative />
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4">{{ $tickets->links() }}</div>
            @endif
        </x-card>

        <x-card title="New ticket" icon="plus" id="new-ticket">
            <form method="POST" action="{{ route('client.support.store') }}" class="flex flex-col gap-3">
                @csrf
                <x-form.field name="subject" label="Subject" maxlength="{{ App\Models\SupportTicket::SUBJECT_MAX }}" required />
                <div class="flex flex-col gap-1.5">
                    <label for="category" class="text-xs font-medium text-ink">What is it about?</label>
                    <select id="category" name="category" required class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                        @foreach ($categories as $category)
                            <option value="{{ $category->value }}" @selected(old('category') === $category->value)>{{ $category->label() }}</option>
                        @endforeach
                    </select>
                    @error('category')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <x-form.textarea name="message" label="How can we help?" rows="6" maxlength="{{ App\Models\SupportTicketMessage::BODY_MAX }}" required
                    hint="Say what you were doing, what you expected and what happened instead." />
                <x-button type="submit" variant="primary">Send ticket</x-button>
                @unless ($seesEveryTicket)
                    <p class="text-xs">Your client's administrators can also see the tickets you open.</p>
                @endunless
            </form>
        </x-card>
    </div>
</x-layouts.dashboard>
