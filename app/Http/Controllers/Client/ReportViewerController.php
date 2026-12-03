<?php

namespace App\Http\Controllers\Client;

use App\Enums\Report;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Membership;
use App\Models\ReportViewer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Which reports a member may open (ADR-32), set by client administrators on the Members page. Administrators open
 * every report anyway; their choices still count if they are made a member later.
 */
class ReportViewerController extends Controller
{
    public function update(Request $request, Client $client, Membership $membership): RedirectResponse
    {
        $validated = $request->validate([
            'reports' => ['array'],
            'reports.*' => [Rule::enum(Report::class)],
        ]);

        $chosen = $validated['reports'] ?? [];
        $reports = collect(Report::cases())->filter(fn (Report $report): bool => in_array($report->value, $chosen, true))->values();

        DB::transaction(function () use ($client, $membership, $reports): void {
            ReportViewer::query()
                ->where('client_id', $client->getKey())
                ->where('user_id', $membership->user_id)
                ->delete();

            foreach ($reports as $report) {
                (new ReportViewer)->forceFill([
                    'client_id' => $client->getKey(),
                    'user_id' => $membership->user_id,
                    'report' => $report,
                ])->save();
            }
        });

        $names = $reports->isEmpty() ? 'no reports' : $reports->map(fn (Report $report): string => $report->label())->join(' and ');

        return redirect()
            ->route('client.members.index', $client)
            ->with('status', "{$membership->user->name} can open {$names}.");
    }
}
