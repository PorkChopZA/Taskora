{{-- Every client's plan (ADR-33). Setting a plan here ends the client's PayFast subscription. Over-limit clients and
    what they keep (ADR-34). --}}
@php
    $selectClasses = 'h-8 rounded-lg border border-line bg-white px-2 text-xs text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20';
@endphp

<x-layouts.dashboard title="Billing">
    <x-slot:leading>
        <x-page-heading title="Billing" subtitle="Platform administration" icon="credit-card" />
    </x-slot:leading>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <x-card>
        <p class="text-xs">Setting a plan by hand stops PayFast charging the client. Use it for clients who pay another way, or to fix a plan.</p>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[1040px] text-left text-sm" data-billing>
                <thead class="bg-surface-muted text-xs font-medium">
                    <tr>
                        <th scope="col" class="rounded-s-lg px-3 py-2">Client</th>
                        <th scope="col" class="px-3 py-2">Plan</th>
                        <th scope="col" class="px-3 py-2">Status</th>
                        <th scope="col" class="px-3 py-2">Paid until</th>
                        <th scope="col" class="px-3 py-2">Over limits</th>
                        <th scope="col" class="rounded-e-lg px-3 py-2">Set by hand</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($clients as $client)
                        @php($subscription = $subscriptions->get($client->id))
                        <tr>
                            <td class="px-3 py-3 text-xs"><a href="{{ route('admin.clients.edit', $client) }}" class="font-medium text-ink hover:underline">{{ $client->name }}</a></td>
                            <td class="px-3 py-3 text-xs">
                                {{ $subscription?->plan->name ?? 'Free' }}
                                @if ($subscription)
                                    <span class="text-ink-subtle">· {{ $subscription->isPayFast() ? 'PayFast, '.Str::lower($subscription->billing_period->label()) : 'by hand' }}{{ $subscription->plan->chargesPerMember() ? ', '.$subscription->members.' members' : '' }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-3">
                                @if ($subscription)
                                    <x-chip :tone="$subscription->status->tone()">{{ $subscription->isEnding() ? 'Ending' : $subscription->status->label() }}</x-chip>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-xs">
                                @if ($subscription?->current_period_ends_at)
                                    <x-time :at="$subscription->current_period_ends_at" format="j M Y" />
                                @endif
                            </td>
                            <td class="px-3 py-3 text-xs" data-keep-status>
                                @if ($limits->isOverLimits($client))
                                    @if ($limits->needsNomination($client))
                                        <x-chip tone="danger">Waiting for a choice</x-chip>
                                    @else
                                        <span class="flex flex-wrap items-center gap-2">
                                            Chose <x-time :at="$client->plan_nominated_at" format="j M Y" />
                                            @if ($limits->nextNominationAt($client))
                                                <form method="POST" action="{{ route('admin.clients.plan.keep-wait.destroy', $client) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <x-button type="submit" size="sm">Let them choose again<span class="sr-only"> ({{ $client->name }})</span></x-button>
                                                </form>
                                            @endif
                                        </span>
                                    @endif
                                @endif
                            </td>
                            <td class="px-3 py-3">
                                <form method="POST" action="{{ route('admin.clients.plan.update', $client) }}" class="flex items-center gap-2">
                                    @csrf
                                    @method('PUT')
                                    <label class="sr-only" for="plan-{{ $client->id }}">Plan for {{ $client->name }}</label>
                                    <select id="plan-{{ $client->id }}" name="plan" class="{{ $selectClasses }}">
                                        @foreach ($plans as $plan)
                                            <option value="{{ $plan->code }}" @selected(($subscription?->plan->code ?? 'free') === $plan->code)>{{ $plan->name }}</option>
                                        @endforeach
                                    </select>
                                    <label class="sr-only" for="members-{{ $client->id }}">Members for {{ $client->name }}</label>
                                    <input id="members-{{ $client->id }}" type="number" name="members" min="1" max="1000" value="{{ $subscription?->members ?? 3 }}" title="Members (Team)" class="{{ $selectClasses }} w-20">
                                    <x-button type="submit" size="sm">Set<span class="sr-only"> plan for {{ $client->name }}</span></x-button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $clients->links() }}</div>
    </x-card>
</x-layouts.dashboard>
