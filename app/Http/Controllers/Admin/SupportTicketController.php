<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\SupportTickets;
use App\Support\TicketCompleted;
use App\Support\TicketTimeline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Support tickets from every client, for platform administrators (ADR-31): the queue with its filters, and each
 * ticket with replies, internal notes, stages, assignment, category and priority. Behind the manage-clients
 * gate. Opening a ticket marks it Viewed the first time and reads the client's replies.
 */
class SupportTicketController extends Controller
{
    /**
     * The stage tabs: the stages still waiting for work, each stage, and everything.
     */
    public const FILTERS = ['open', 'new', 'viewed', 'in_progress', 'completed', 'all'];

    public const ASSIGNED = ['anyone', 'mine', 'unassigned'];

    /**
     * Urgent and High first, in SQL so pagination keeps the order; the same ranks as TicketPriority::rank().
     */
    private const PRIORITY_ORDER = "CASE priority WHEN 'urgent' THEN 3 WHEN 'high' THEN 2 WHEN 'normal' THEN 1 ELSE 0 END DESC";

    public function __construct(private SupportTickets $tickets) {}

    public function index(Request $request): View
    {
        $filter = self::pick($request, 'status', self::FILTERS, 'open');
        $assigned = self::pick($request, 'assigned', self::ASSIGNED, 'anyone');
        $category = TicketCategory::tryFrom((string) $request->query('category'));
        $priority = TicketPriority::tryFrom((string) $request->query('priority'));
        $admin = $request->user();

        // The other filters apply to every stage tab and its count.
        $query = fn (string $stage): Builder => self::forStage($stage)
            ->when($assigned === 'mine', fn (Builder $query) => $query->where('assigned_to', $admin->getKey()))
            ->when($assigned === 'unassigned', fn (Builder $query) => $query->whereNull('assigned_to'))
            ->when($category, fn (Builder $query) => $query->where('category', $category))
            ->when($priority, fn (Builder $query) => $query->where('priority', $priority));

        return view('admin.support.index', [
            'filter' => $filter,
            'assigned' => $assigned,
            'category' => $category,
            'priority' => $priority,
            'counts' => collect(self::FILTERS)->mapWithKeys(fn (string $stage): array => [$stage => $query($stage)->count()]),
            'tickets' => $query($filter)
                ->with(['client', 'opener', 'assignee'])
                ->orderByRaw(self::PRIORITY_ORDER)
                ->latest('last_activity_at')
                ->latest('id')
                ->paginate(50)
                ->withQueryString(),
            'categories' => TicketCategory::cases(),
            'priorities' => TicketPriority::cases(),
        ]);
    }

    public function show(Request $request, SupportTicket $supportTicket): View
    {
        $this->tickets->markViewed($supportTicket, $request->user());
        $this->tickets->markReadByAdmin($supportTicket);

        return view('admin.support.show', [
            'ticket' => $supportTicket->load(['client', 'opener', 'assignee']),
            'timeline' => TicketTimeline::for($supportTicket, forAdmin: true),
            'admins' => User::query()->where('is_platform_admin', true)->orderBy('name')->get(),
            'statuses' => TicketStatus::cases(),
            'categories' => TicketCategory::cases(),
            'priorities' => TicketPriority::cases(),
        ]);
    }

    /**
     * A reply the client sees, or an internal note they never see.
     */
    public function comment(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:'.SupportTicketMessage::BODY_MAX],
            'internal' => ['boolean'],
        ]);

        if ($request->boolean('internal')) {
            $this->tickets->note($supportTicket, $request->user(), $validated['body']);

            return $this->backToTicket($supportTicket, 'Internal note added. The client doesn\'t see it.');
        }

        try {
            $this->tickets->comment($supportTicket, $request->user(), $validated['body']);
        } catch (TicketCompleted) {
            throw ValidationException::withMessages(['body' => 'This ticket is completed, so it takes no more replies. Move it back to In progress first, or add an internal note.']);
        }

        return $this->backToTicket($supportTicket, 'Reply sent. The person who opened the ticket was emailed.');
    }

    public function status(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', Rule::enum(TicketStatus::class)]]);
        $to = TicketStatus::from($validated['status']);

        if (! $this->tickets->changeStatus($supportTicket, $request->user(), $to)) {
            return $this->backToTicket($supportTicket, 'The ticket is already '.$to->label().'.');
        }

        return $this->backToTicket($supportTicket, 'Moved to '.$to->label().'. The person who opened the ticket was emailed.');
    }

    /**
     * Assign the ticket to a platform administrator, or unassign it (an empty assignee).
     */
    public function assign(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        $validated = $request->validate([
            'assignee' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('is_platform_admin', true)],
        ]);

        $assignee = isset($validated['assignee']) ? User::query()->findOrFail($validated['assignee']) : null;

        if (! $this->tickets->assign($supportTicket, $request->user(), $assignee)) {
            return $this->backToTicket($supportTicket, 'Nothing changed.');
        }

        return $this->backToTicket($supportTicket, $assignee === null ? 'Ticket unassigned.' : "Assigned to {$assignee->name}.");
    }

    public function classify(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', Rule::enum(TicketCategory::class)],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
        ]);

        $this->tickets->classify($supportTicket, $request->user(), TicketCategory::from($validated['category']), TicketPriority::from($validated['priority']));

        return $this->backToTicket($supportTicket, 'Category and priority saved.');
    }

    /**
     * One stage tab's tickets. Deleted clients' tickets are left out.
     *
     * @return Builder<SupportTicket>
     */
    private static function forStage(string $stage): Builder
    {
        $tickets = SupportTicket::query()->whereHas('client');

        return match ($stage) {
            'all' => $tickets,
            'open' => $tickets->open(),
            default => $tickets->where('status', TicketStatus::from($stage)),
        };
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function pick(Request $request, string $key, array $allowed, string $default): string
    {
        $value = $request->query($key);

        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function backToTicket(SupportTicket $ticket, string $status): RedirectResponse
    {
        return redirect()->route('admin.support.show', $ticket)->with('status', $status);
    }
}
