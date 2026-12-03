{{-- The signed PayFast checkout form (ADR-33). The plan changes only when PayFast's notification confirms payment. --}}
<x-layouts.dashboard title="Checkout · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading title="Checkout" :subtitle="$client->name" icon="credit-card" />
    </x-slot:leading>

    <x-card class="max-w-xl">
        <form method="POST" action="{{ $processUrl }}" class="flex flex-col gap-3" data-payfast-form>
            @foreach ($fields as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <p class="text-sm font-medium text-ink">{{ $subscription->plan->name }}, {{ Str::lower($subscription->billing_period->label()) }}</p>
            <p class="text-xs">
                {{ App\Models\Plan::formatCents($subscription->amount_cents, $subscription->plan->currency) }} now, then every {{ $subscription->billing_period === App\Enums\BillingPeriod::Monthly ? 'month' : 'year' }} until you cancel.
                @if ($subscription->plan->chargesPerMember())
                    For {{ $subscription->members }} members.
                @endif
            </p>
            <p class="text-xs">You pay on PayFast's secure page. i2wT never sees your card details.</p>
            <div class="flex flex-wrap gap-2">
                <x-button type="submit" variant="primary">Continue to PayFast</x-button>
                <x-button :href="route('client.plan.show')">Back</x-button>
            </div>
        </form>
    </x-card>
</x-layouts.dashboard>
