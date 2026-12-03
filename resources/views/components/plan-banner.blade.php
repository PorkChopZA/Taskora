{{--
    On client pages (ADR-33): a warning while a payment is overdue or the plan is read-only, and the error when a
    change was refused because the plan is read-only (EnsureClientIsWritable).
--}}
@props(['client'])

@php
    $subscription = app(App\Billing\PlanLimits::class)->subscriptionFor($client);
    $status = $subscription?->status;
@endphp

@error('plan')
    <p role="alert" class="mb-4 flex items-center gap-2 rounded-lg bg-danger-soft px-3 py-2 text-xs font-medium text-danger">
        <x-icon name="exclamation-triangle" class="size-4" />
        {{ $message }}
    </p>
@enderror

@if ($status === App\Enums\SubscriptionStatus::ReadOnly)
    <p class="mb-4 rounded-lg bg-danger-soft px-3 py-2 text-xs font-medium text-danger" data-plan-banner>
        {{ $client->name }} is read-only because its plan isn't paid. Everything is still here.
        @can('manage-members', $client)
            <a href="{{ route('client.plan.show') }}" class="underline">Pay on the Plan page</a>.
        @else
            Ask an administrator to pay.
        @endcan
    </p>
@elseif ($status === App\Enums\SubscriptionStatus::PastDue)
    @can('manage-members', $client)
        <p class="mb-4 rounded-lg bg-warning-soft px-3 py-2 text-xs font-medium text-warning" data-plan-banner>
            The last payment for {{ $client->name }} failed. Pay before <x-time :at="$subscription->grace_ends_at" format="j M Y" /> to keep making changes.
            <a href="{{ route('client.plan.show') }}" class="underline">Open the Plan page</a>.
        </p>
    @endcan
@endif
