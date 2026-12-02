<?php

namespace App\Http\Controllers\Client;

use App\Enums\TicketCategory;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Support\SupportTickets;
use App\Support\TicketCompleted;
use App\Support\TicketTimeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The client's Support pages (ADR-31): its tickets to the platform administrators, a form to open one, and each
 * ticket's timeline with a comment box. The client's administrators see all of its tickets, members only their
 * own. Open while the client is suspended (SetCurrentClient).
 */
class SupportTicketController extends Controller
{
    public const TABS = ['open', 'completed'];

    public function __construct(private SupportTickets $tickets) {}

    public function index(Request $request, Client $client): View
    {
        Gate::authorize('viewAny', [SupportTicket::class, $client]);

        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'open';
        $visible = fn () => $client->supportTickets()->getQuery()->visibleTo($request->user(), $client);

        return view('client.support.index', [
            'client' => $client,
            'tab' => $tab,
            'counts' => [
                'open' => $visible()->open()->count(),
                'completed' => $visible()->completed()->count(),
            ],
            'tickets' => $visible()
                ->when($tab === 'completed', fn ($query) => $query->completed(), fn ($query) => $query->open())
                ->with('opener')
                ->latest('last_activity_at')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'seesEveryTicket' => Gate::allows('manage-members', $client),
            'categories' => TicketCategory::cases(),
        ]);
    }

    public function store(Request $request, Client $client): RedirectResponse
    {
        Gate::authorize('create', [SupportTicket::class, $client]);

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:'.SupportTicket::SUBJECT_MAX],
            'category' => ['required', Rule::enum(TicketCategory::class)],
            'message' => ['required', 'string', 'max:'.SupportTicketMessage::BODY_MAX],
        ]);

        $ticket = $this->tickets->open($client, $request->user(), $validated['subject'], TicketCategory::from($validated['category']), $validated['message']);

        return redirect()
            ->route('client.support.show', ['supportTicket' => $ticket])
            ->with('status', "Ticket #{$ticket->number} was sent. We'll email you when it moves on.");
    }

    public function show(Request $request, Client $client, SupportTicket $supportTicket): View
    {
        Gate::authorize('view', $supportTicket);

        $this->tickets->markSeenByOpener($supportTicket, $request->user());

        return view('client.support.show', [
            'client' => $client,
            'ticket' => $supportTicket->load('opener'),
            'timeline' => TicketTimeline::for($supportTicket, forAdmin: false),
        ]);
    }

    public function comment(Request $request, Client $client, SupportTicket $supportTicket): RedirectResponse
    {
        Gate::authorize('view', $supportTicket);

        $validated = $request->validate(['body' => ['required', 'string', 'max:'.SupportTicketMessage::BODY_MAX]]);

        try {
            $this->tickets->comment($supportTicket, $request->user(), $validated['body']);
        } catch (TicketCompleted) {
            throw ValidationException::withMessages(['body' => 'This ticket is completed, so it takes no more comments. Open a new ticket if you still need help.']);
        }

        return redirect()
            ->to(route('client.support.show', ['supportTicket' => $supportTicket]).'#reply')
            ->with('status', 'Comment sent to the support team.');
    }
}
