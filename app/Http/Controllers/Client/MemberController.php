<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Enums\Report;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Membership;
use App\Models\ReportViewer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A client's members and pending invitations (plan Phase 2), and which reports each member may open (ADR-32).
 * Client administrators and platform administrators only. A client always keeps at least one administrator (ADR-6).
 */
class MemberController extends Controller
{
    public function index(Client $client, PlanLimits $limits): View
    {
        return view('client.members.index', [
            'client' => $client,
            'memberships' => $client->memberships()
                ->with('user')
                ->get()
                ->sortBy(fn (Membership $membership): string => ($membership->isAdmin() ? '0' : '1').mb_strtolower($membership->user->name))
                ->values(),
            'invitations' => $client->invitations()->open()->with(['inviter', 'boards'])->latest()->get(),
            'roles' => Role::cases(),
            'boards' => $client->boards()->active()->orderBy('name')->get(),
            'memberLimitMessage' => $limits->canAddMember($client) ? null : $limits->memberLimitMessage($client),
            'reports' => Report::cases(),
            'reportsByUser' => ReportViewer::query()
                ->where('client_id', $client->getKey())
                ->get(['user_id', 'report'])
                ->groupBy('user_id')
                ->map(fn ($viewers): array => $viewers->pluck('report')->all()),
        ]);
    }

    public function update(Request $request, Client $client, Membership $membership): RedirectResponse
    {
        $validated = $request->validate(['role' => ['required', Rule::enum(Role::class)]]);
        $role = Role::from($validated['role']);

        DB::transaction(function () use ($client, $membership, $role): void {
            if ($role !== Role::Admin) {
                $this->ensureAnotherAdminRemains($client, $membership);
            }

            $membership->update(['role' => $role]);
        });

        return redirect()
            ->route('client.members.index', $client)
            ->with('status', "{$membership->user->name} is now ".($role === Role::Admin ? 'an administrator' : 'a member').'.');
    }

    public function destroy(Request $request, Client $client, Membership $membership): RedirectResponse
    {
        DB::transaction(function () use ($client, $membership): void {
            $this->ensureAnotherAdminRemains($client, $membership);

            $membership->delete();
        });

        if ($membership->user->is($request->user()) && ! $request->user()->is_platform_admin) {
            return redirect()->route('dashboard')->with('status', "You have left {$client->name}.");
        }

        return redirect()
            ->route('client.members.index', $client)
            ->with('status', "Removed {$membership->user->name} from {$client->name}.");
    }

    /**
     * Refuse when the membership is the client's last administrator. Locks the client's admin rows so two
     * requests can't each remove a different "other" admin at the same time.
     *
     * @throws ValidationException
     */
    private function ensureAnotherAdminRemains(Client $client, Membership $membership): void
    {
        if (! $membership->isAdmin()) {
            return;
        }

        $otherAdmins = $client->memberships()
            ->where('role', Role::Admin)
            ->whereKeyNot($membership->getKey())
            ->lockForUpdate()
            ->count();

        if ($otherAdmins === 0) {
            throw ValidationException::withMessages([
                'membership' => "{$client->name} must keep at least one administrator. Make someone else an administrator first.",
            ]);
        }
    }
}
