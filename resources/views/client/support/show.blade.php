<x-layouts.dashboard title="#{{ $ticket->number }} · Support · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading :title="'#'.$ticket->number.' '.$ticket->subject" :subtitle="'Support · '.$client->name" icon="lifebuoy" />
    </x-slot:leading>

    <x-slot:actions>
        <x-button :href="route('client.support.index')">All tickets</x-button>
    </x-slot:actions>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <div class="grid gap-4 lg:grid-cols-[1fr_280px] lg:items-start">
        <div class="flex flex-col gap-4">
            <x-card>
                <x-support-timeline :timeline="$timeline" />
            </x-card>

            <x-card title="Reply" icon="chat-bubble-left-right" id="reply">
                @if ($ticket->isCompleted())
                    <p class="text-sm">This ticket is completed, so it takes no more comments. If you still need help, <a href="{{ route('client.support.index') }}#new-ticket" class="font-medium text-primary hover:underline">open a new ticket</a>.</p>
                @else
                    <form method="POST" action="{{ route('client.support.comment', ['supportTicket' => $ticket]) }}" class="flex flex-col gap-3">
                        @csrf
                        <x-form.textarea name="body" label="Your comment" rows="4" maxlength="{{ App\Models\SupportTicketMessage::BODY_MAX }}" required />
                        <x-button type="submit" variant="primary" class="self-start">Send comment</x-button>
                    </form>
                @endif
            </x-card>
        </div>

        <x-card title="Details" icon="document-text">
            <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-2 text-xs">
                <dt>Stage</dt>
                <dd><x-chip :tone="$ticket->status->tone()">{{ $ticket->status->label() }}</x-chip></dd>
                <dt>About</dt>
                <dd class="text-ink">{{ $ticket->category->label() }}</dd>
                <dt>Opened by</dt>
                <dd class="text-ink">{{ $ticket->opener?->name ?? 'A former member' }}</dd>
                <dt>Opened</dt>
                <dd class="text-ink"><x-time :at="$ticket->created_at" /></dd>
            </dl>
        </x-card>
    </div>
</x-layouts.dashboard>
