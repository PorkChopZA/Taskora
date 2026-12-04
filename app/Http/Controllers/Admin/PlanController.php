<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Platform administrators edit the plans (ADR-33): names, prices in rand, members included, and every limit. A paid
 * plan can be bought only once it is active and has a price. Free always stays active. Changes are logged.
 * Existing subscriptions keep the amount they signed up for; new limits apply to every client on the plan at once.
 */
class PlanController extends Controller
{
    public function index(): View
    {
        return view('admin.plans.index', ['plans' => Plan::query()->ordered()->get()]);
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $rand = ['required', 'numeric', 'min:0', 'max:1000000'];
        $count = ['nullable', 'integer', 'min:0', 'max:100000'];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'price_monthly' => $rand,
            'price_yearly' => $rand,
            'price_per_member_monthly' => $rand,
            'price_per_member_yearly' => $rand,
            'included_members' => ['required', 'integer', 'min:1', 'max:1000'],
            'max_boards' => $count,
            'max_members' => $count,
            'reports' => ['required', Rule::in(Plan::REPORT_LEVELS)],
        ]);

        $before = $plan->only(['name', 'price_monthly_cents', 'price_yearly_cents', 'price_per_member_monthly_cents', 'price_per_member_yearly_cents', 'included_members', 'limits', 'is_active']);
        $cents = fn (string $key): int => (int) round(((float) $validated[$key]) * 100);

        $plan->fill([
            'name' => $validated['name'],
            'price_monthly_cents' => $cents('price_monthly'),
            'price_yearly_cents' => $cents('price_yearly'),
            'price_per_member_monthly_cents' => $cents('price_per_member_monthly'),
            'price_per_member_yearly_cents' => $cents('price_per_member_yearly'),
            'included_members' => (int) $validated['included_members'],
            'prices_include_vat' => $request->boolean('prices_include_vat'),
            'is_active' => $plan->isFree() || $request->boolean('is_active'),
            'limits' => [
                // An empty box means unlimited.
                'max_boards' => $validated['max_boards'] === null ? null : (int) $validated['max_boards'],
                'max_members' => $validated['max_members'] === null ? null : (int) $validated['max_members'],
                'file_uploads' => $request->boolean('file_uploads'),
                'outside_comments' => $request->boolean('outside_comments'),
                'calendar' => $request->boolean('calendar'),
                'team_calendar' => $request->boolean('team_calendar'),
                'reports' => $validated['reports'],
                'api' => $request->boolean('api'),
            ],
        ])->save();

        Log::info('billing.plan_changed', ['plan' => $plan->code, 'by' => $request->user()->getKey(), 'changed' => array_keys(array_diff_assoc(array_map('json_encode', $plan->only(array_keys($before))), array_map('json_encode', $before)))]);

        return redirect()->to(route('admin.plans.index').'#plan-'.$plan->code)->with('status', "Saved {$plan->name}.");
    }
}
