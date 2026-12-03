{{-- A client's plan (ADR-33): current plan and usage, Team members, cancelling, the plans to choose from, and payments. --}}
@php
    $selectClasses = 'h-9 rounded-lg border border-line bg-white px-2 text-xs text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20';
    $count = fn (?int $value, string $noun): string => $value === null ? 'Unlimited '.Str::plural($noun) : $value.' '.Str::plural($noun, $value);
    $reportLabels = ['basic' => 'Basic reports', 'advanced' => 'Advanced reports', 'custom' => 'Advanced and custom reports'];
    $features = function (App\Models\Plan $option) use ($count, $reportLabels): array {
        $limits = $option->limits;

        return array_values(array_filter([
            // A null limit means unlimited; never `?? 0` on it.
            $count(array_key_exists('max_boards', $limits) ? $limits['max_boards'] : 0, 'board'),
            $option->chargesPerMember() ? "Team members, {$option->included_members} included" : 'For one person',
            ($limits['file_uploads'] ?? false) ? 'File uploads' : 'No file uploads',
            ($limits['team_calendar'] ?? false) ? 'Member and team calendar' : (($limits['calendar'] ?? false) ? 'Calendar' : null),
            $reportLabels[$limits['reports'] ?? ''] ?? null,
            ($limits['api'] ?? false) ? 'API for DevOps integrations' : null,
            'Support',
        ]));
    };
@endphp

<x-layouts.dashboard title="Plan · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading title="Plan" :subtitle="$client->name" icon="credit-card" />
    </x-slot:leading>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    @foreach (['plan', 'members'] as $field)
        @error($field)
            <p role="alert" class="mb-4 flex items-center gap-2 rounded-lg bg-danger-soft px-3 py-2 text-xs font-medium text-danger">
                <x-icon name="exclamation-triangle" class="size-4" />
                {{ $message }}
            </p>
        @enderror
    @endforeach

    <div class="flex max-w-6xl flex-col gap-4">
        <x-card title="Current plan" icon="credit-card">
            <div class="flex flex-wrap items-start justify-between gap-4" data-current-plan>
                <div class="flex flex-col gap-1">
                    <p class="flex items-center gap-2 text-lg font-semibold text-ink">
                        {{ $plan->name }}
                        @if ($subscription)
                            <x-chip :tone="$subscription->status->tone()">{{ $subscription->status->label() }}</x-chip>
                        @endif
                    </p>
                    @if (! $subscription)
                        <p class="text-xs">Free, for one person.</p>
                    @elseif ($subscription->isPayFast())
                        <p class="text-xs">
                            {{ App\Models\Plan::formatCents($subscription->amount_cents, $plan->currency) }} {{ Str::lower($subscription->billing_period->label()) }}, paid through PayFast.
                            @if ($subscription->current_period_ends_at)
                                {{ $subscription->isEnding() ? 'Ends' : 'Paid until' }} <x-time :at="$subscription->current_period_ends_at" format="j M Y" />.
                            @endif
                        </p>
                    @else
                        <p class="text-xs">Set by the i2wT team.</p>
                    @endif
                </div>

                <dl class="grid grid-cols-2 gap-x-6 gap-y-1 text-xs">
                    <dt>Active boards</dt>
                    <dd class="font-medium text-ink" data-usage-boards>{{ $boards }} of {{ $maxBoards ?? 'unlimited' }}</dd>
                    <dt>People and invitations</dt>
                    <dd class="font-medium text-ink" data-usage-people>{{ $people }} of {{ $capacity ?? 'unlimited' }}</dd>
                </dl>
            </div>

            @if ($subscription?->status === App\Enums\SubscriptionStatus::PastDue)
                <p class="mt-4 rounded-lg bg-warning-soft px-3 py-2 text-xs font-medium text-warning">
                    The last payment failed. Everything keeps working until <x-time :at="$subscription->grace_ends_at" format="j M Y" />; after that your boards become read-only until the plan is paid. Pay by choosing the plan again below.
                </p>
            @elseif ($subscription?->status === App\Enums\SubscriptionStatus::ReadOnly)
                <p class="mt-4 rounded-lg bg-danger-soft px-3 py-2 text-xs font-medium text-danger">
                    Your boards are read-only because the plan isn't paid. Everything is still there. Choose a plan below to pay and make changes again.
                </p>
            @endif

            @if ($overLimits)
                <p class="mt-4 text-xs" data-over-limits>
                    You have more than {{ $plan->name }} allows. Nothing is removed: choose which boards and members to keep, and the rest stays read-only until you choose a bigger plan.
                    <a href="{{ route('client.plan.keep') }}" class="font-medium underline">{{ $needsNomination ? 'Choose what to keep' : 'See what you keep' }}</a>.
                </p>
            @endif

            @if ($pending)
                <p class="mt-4 text-xs">A checkout for {{ $pending->plan->name }} is waiting for PayFast's confirmation. If you didn't finish paying, choose a plan again.</p>
            @endif

            @if ($subscription && $plan->chargesPerMember() && ! $subscription->isEnding())
                <form method="POST" action="{{ route('client.plan.members') }}" class="mt-4 flex flex-wrap items-end gap-2" data-plan-members>
                    @csrf
                    @method('PUT')
                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                        Members paid for
                        <input type="number" name="members" min="{{ $plan->included_members }}" max="1000" value="{{ $subscription->members }}" class="{{ $selectClasses }} w-28">
                    </label>
                    <x-button type="submit" size="sm" class="h-9">Change members</x-button>
                    <p class="basis-full text-xs">{{ $plan->included_members }} members are included. Each extra member costs {{ App\Models\Plan::formatCents($subscription->billing_period === App\Enums\BillingPeriod::Monthly ? $plan->price_per_member_monthly_cents : $plan->price_per_member_yearly_cents, $plan->currency) }} {{ $subscription->billing_period === App\Enums\BillingPeriod::Monthly ? 'a month' : 'a year' }}, from the next payment.</p>
                </form>
            @endif

            @if ($subscription && ! $subscription->isEnding())
                <details class="mt-4 text-xs" data-plan-cancel>
                    <summary class="cursor-pointer font-medium text-danger">Cancel plan</summary>
                    <form method="POST" action="{{ route('client.plan.cancel') }}" class="mt-2 flex flex-wrap items-center gap-2">
                        @csrf
                        @method('DELETE')
                        <p class="basis-full">{{ $plan->name }} stays active until the end of the period already paid for. Then {{ $client->name }} moves to Free. Nothing is deleted.</p>
                        <x-button type="submit" size="sm" class="text-danger">Yes, cancel {{ $plan->name }}</x-button>
                    </form>
                </details>
            @endif
        </x-card>

        <x-card title="Plans" icon="star">
            @unless ($checkoutAvailable)
                <p class="mb-4 text-xs">Online payment isn't set up yet. Contact support to change your plan.</p>
            @endunless

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($plans as $option)
                    <section @class(['flex flex-col gap-3 rounded-card border p-4', 'border-primary' => $option->is($plan), 'border-line' => ! $option->is($plan)]) data-plan="{{ $option->code }}">
                        <div>
                            <h3 class="flex items-center gap-2 text-sm font-semibold text-ink">
                                {{ $option->name }}
                                @if ($option->is($plan))
                                    <x-chip tone="primary">Current</x-chip>
                                @endif
                            </h3>
                            <p class="mt-1 text-xs">
                                @if ($option->isFree())
                                    Free
                                @elseif ($option->price_monthly_cents > 0)
                                    {{ App\Models\Plan::formatCents($option->price_monthly_cents, $option->currency) }} a month
                                    @if ($option->price_yearly_cents > 0)
                                        or {{ App\Models\Plan::formatCents($option->price_yearly_cents, $option->currency) }} a year
                                    @endif
                                    @if ($option->chargesPerMember() && $option->price_per_member_monthly_cents > 0)
                                        <br>+ {{ App\Models\Plan::formatCents($option->price_per_member_monthly_cents, $option->currency) }} a month per extra member
                                    @endif
                                    @unless ($option->prices_include_vat)
                                        <br><span class="text-ink-subtle">Excluding VAT</span>
                                    @endunless
                                @else
                                    Price coming soon
                                @endif
                            </p>
                        </div>

                        <ul class="flex grow flex-col gap-1 text-xs">
                            @foreach ($features($option) as $feature)
                                <li class="flex items-start gap-1.5"><x-icon name="check-circle" class="mt-px size-3.5 shrink-0 text-primary" />{{ $feature }}</li>
                            @endforeach
                        </ul>

                        @php
                            $periodsOnSale = array_values(array_filter($periods, fn ($period) => $option->isPurchasable($period)));
                        @endphp

                        @if (! $option->isFree() && $checkoutAvailable && $periodsOnSale !== [])
                            <form method="POST" action="{{ route('client.plan.checkout') }}" class="flex flex-col gap-2" data-checkout="{{ $option->code }}">
                                @csrf
                                <input type="hidden" name="plan" value="{{ $option->code }}">
                                <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                                    Billing
                                    <select name="period" class="{{ $selectClasses }}">
                                        @foreach ($periodsOnSale as $period)
                                            <option value="{{ $period->value }}">{{ $period->label() }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                @if ($option->chargesPerMember())
                                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">
                                        Members
                                        <input type="number" name="members" min="{{ $option->included_members }}" max="1000" value="{{ max($option->included_members, $people) }}" class="{{ $selectClasses }}">
                                    </label>
                                @endif
                                <x-button type="submit" variant="primary" size="sm" class="h-9">{{ $option->is($plan) ? 'Pay for '.$option->name : 'Choose '.$option->name }}</x-button>
                            </form>
                        @elseif (! $option->isFree() && ! $option->is($plan))
                            <p class="text-xs text-ink-subtle">Not available yet</p>
                        @endif
                    </section>
                @endforeach
            </div>

            <p class="mt-4 text-xs">Changing plan starts a new PayFast subscription; the old one stops when the new one is paid. Moving to a smaller plan never deletes anything.</p>
        </x-card>

        <x-card title="Payments" icon="document-text">
            @if ($payments->isEmpty())
                <p class="text-xs">No payments yet.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[480px] text-left text-sm" data-payments>
                        <thead class="bg-surface-muted text-xs font-medium">
                            <tr>
                                <th scope="col" class="rounded-s-lg px-3 py-2">Date</th>
                                <th scope="col" class="px-3 py-2">Plan</th>
                                <th scope="col" class="px-3 py-2">Status</th>
                                <th scope="col" class="rounded-e-lg px-3 py-2">Amount</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($payments as $payment)
                                <tr>
                                    <td class="px-3 py-2 text-xs"><x-time :at="$payment->received_at" format="j M Y" /></td>
                                    <td class="px-3 py-2 text-xs">{{ $payment->subscription->plan->name }}</td>
                                    <td class="px-3 py-2 text-xs">{{ Str::ucfirst(Str::lower($payment->payment_status)) }}</td>
                                    <td class="px-3 py-2 text-xs">{{ App\Models\Plan::formatCents($payment->amount_gross_cents) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>
</x-layouts.dashboard>
