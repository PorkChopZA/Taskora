<?php

namespace App\Http\Controllers\Client;

use App\Billing\PlanLimits;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Client;
use App\Models\Membership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Settings → Plan → Keep (ADR-34): a client over its plan's limits chooses which active boards and which members to
 * keep, up to the plan's allowance. The rest stays, read-only, until the client upgrades or chooses again. A choice
 * can be changed once every PlanLimits::NOMINATION_DAYS days; a missing or no-longer-valid one can always be made.
 * Client administrators and platform administrators only (manage-members).
 */
class PlanKeepController extends Controller
{
    public function show(Client $client, PlanLimits $limits): View|RedirectResponse
    {
        if (! $limits->isOverLimits($client)) {
            return redirect()->route('client.plan.show')->with('status', "{$client->name} is within its plan, so everything can be used.");
        }

        return view('client.plan.keep', [
            'client' => $client,
            'plan' => $limits->planFor($client),
            'chooseBoards' => $limits->isOverBoardLimit($client),
            'chooseMembers' => $limits->isOverMemberLimit($client),
            'maxBoards' => $limits->maxBoards($client),
            'capacity' => $limits->memberCapacity($client),
            'boards' => $client->boards()->active()->orderBy('name')->get(),
            'memberships' => $client->memberships()->with('user')->get()->sortBy(fn (Membership $membership): string => mb_strtolower($membership->user->name))->values(),
            'hasValidNomination' => $limits->hasValidNomination($client),
            'nextNominationAt' => $limits->nextNominationAt($client),
        ]);
    }

    public function update(Request $request, Client $client, PlanLimits $limits): RedirectResponse
    {
        if (! $limits->isOverLimits($client)) {
            return redirect()->route('client.plan.show')->with('status', "{$client->name} is within its plan, so everything can be used.");
        }

        if (($next = $limits->nextNominationAt($client)) !== null) {
            throw ValidationException::withMessages(['keep' => 'You can change what you keep again on '.$request->user()->localTime($next)->format('j F Y').', or now by moving to a bigger plan.']);
        }

        $validated = $request->validate([
            'boards' => ['array'],
            'boards.*' => ['uuid'],
            'members' => ['array'],
            'members.*' => ['uuid'],
        ]);

        $chooseBoards = $limits->isOverBoardLimit($client);
        $chooseMembers = $limits->isOverMemberLimit($client);
        $boardIds = $chooseBoards ? $client->boards()->active()->whereIn('id', $validated['boards'] ?? [])->pluck('id')->all() : [];
        $kept = $chooseMembers ? $client->memberships()->whereIn('user_id', $validated['members'] ?? [])->get() : collect();

        if ($chooseBoards) {
            $max = (int) $limits->maxBoards($client);

            if ($boardIds === [] || count($boardIds) > $max) {
                throw ValidationException::withMessages(['boards' => 'Choose between 1 and '.$max.' '.str('board')->plural($max).'.']);
            }
        }

        if ($chooseMembers) {
            $capacity = (int) $limits->memberCapacity($client);

            if ($kept->count() > $capacity) {
                throw ValidationException::withMessages(['members' => 'Choose at most '.$capacity.' '.str('member')->plural($capacity).'.']);
            }

            if (! $kept->contains(fn (Membership $membership): bool => $membership->role === Role::Admin)) {
                throw ValidationException::withMessages(['members' => 'Keep at least one administrator, so someone can manage the client.']);
            }

            if ($request->user()->roleIn($client) !== null && ! $kept->contains('user_id', $request->user()->getKey())) {
                throw ValidationException::withMessages(['members' => 'Keep yourself, or ask another administrator to choose.']);
            }
        }

        DB::transaction(function () use ($client, $chooseBoards, $chooseMembers, $boardIds, $kept): void {
            if ($chooseBoards) {
                $boards = Board::query()->withoutGlobalScopes()->where('client_id', $client->getKey());
                (clone $boards)->update(['kept_at' => null]);
                (clone $boards)->whereIn('id', $boardIds)->update(['kept_at' => now()]);
            }

            if ($chooseMembers) {
                $client->memberships()->update(['kept_at' => null]);
                $client->memberships()->whereIn('id', $kept->modelKeys())->update(['kept_at' => now()]);
            }

            $client->forceFill(['plan_nominated_at' => now()])->save();
        });

        Log::info('billing.plan_nominated', ['client_id' => $client->getKey(), 'by' => $request->user()->getKey(), 'boards' => count($boardIds), 'members' => $kept->count()]);

        return redirect()->route('client.plan.show')->with('status', 'Saved. What you keep can be used again; everything else stays, read-only.');
    }
}
