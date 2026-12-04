{{--
    Platform administrators edit the plans (ADR-33). Prices in rand; an empty limit means unlimited. Each plan has its
    own tab (<x-tabs>). Saving goes back to #plan-{code}, and resources/js/app.js opens that plan's tab; a form sent back
    with errors opens its own tab through the hidden plan field.
--}}
@php
    $inputClasses = 'h-9 w-full rounded-lg border border-line bg-white px-2 text-xs text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20';
    $rand = fn (int $cents): string => number_format($cents / 100, 2, '.', '');
    $selectedTab = max(0, (int) $plans->search(fn ($plan) => $plan->code === old('plan')));
    $features = ['file_uploads' => 'File uploads', 'outside_comments' => 'Outside comments', 'calendar' => 'Calendar', 'team_calendar' => 'Member and team calendar', 'api' => 'API'];
@endphp

<x-layouts.dashboard title="Plans">
    <x-slot:leading>
        <x-page-heading title="Plans" subtitle="Platform administration" icon="credit-card" />
    </x-slot:leading>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    @if ($errors->any())
        <p role="alert" class="mb-4 rounded-lg bg-danger-soft px-3 py-2 text-xs font-medium text-danger">{{ $errors->first() }}</p>
    @endif

    <p class="mb-4 max-w-3xl text-xs">A paid plan can be bought once it is active and has a price. Limits apply to every client on the plan straight away; clients already subscribed keep paying the amount they signed up for. Leave a limit empty for unlimited.</p>

    <div class="max-w-2xl">
        <x-tabs id="plans" label="Plans" :tabs="$plans->pluck('name')->all()" :selected="$selectedTab" class="mb-4" />

        @foreach ($plans->values() as $index => $plan)
            <x-tab-panel id="plans" :index="$index" :selected="$selectedTab" class="outline-none">
            <x-card id="plan-{{ $plan->code }}" :title="$plan->name.' ('.$plan->code.')'" icon="credit-card">
                <form method="POST" action="{{ route('admin.plans.update', $plan) }}" class="grid grid-cols-2 gap-3" data-plan-form="{{ $plan->code }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="plan" value="{{ $plan->code }}">
                    <label class="col-span-2 flex flex-col gap-1 text-xs font-medium text-ink">Name
                        <input name="name" value="{{ $plan->name }}" maxlength="64" required class="{{ $inputClasses }}">
                    </label>
                    @foreach (['price_monthly' => 'Monthly price (R)', 'price_yearly' => 'Yearly price (R)', 'price_per_member_monthly' => 'Extra member, monthly (R)', 'price_per_member_yearly' => 'Extra member, yearly (R)'] as $field => $label)
                        <label class="flex flex-col gap-1 text-xs font-medium text-ink">{{ $label }}
                            <input type="number" step="0.01" min="0" name="{{ $field }}" value="{{ $rand($plan->{$field.'_cents'}) }}" required class="{{ $inputClasses }}">
                        </label>
                    @endforeach
                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">Members included
                        <input type="number" min="1" name="included_members" value="{{ $plan->included_members }}" required class="{{ $inputClasses }}">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">Reports
                        <select name="reports" class="{{ $inputClasses }}">
                            @foreach (App\Models\Plan::REPORT_LEVELS as $level)
                                <option value="{{ $level }}" @selected(($plan->limits['reports'] ?? null) === $level)>{{ ucfirst($level) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">Max active boards
                        <input type="number" min="0" name="max_boards" value="{{ $plan->limits['max_boards'] ?? '' }}" placeholder="Unlimited" class="{{ $inputClasses }}">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-ink">Max people
                        <input type="number" min="0" name="max_members" value="{{ $plan->limits['max_members'] ?? '' }}" placeholder="Unlimited (paid per member)" class="{{ $inputClasses }}">
                    </label>
                    <fieldset class="col-span-2 flex flex-wrap gap-x-4 gap-y-2 text-xs text-ink">
                        @foreach ($features as $key => $label)
                            <label class="flex items-center gap-2"><input type="checkbox" name="{{ $key }}" value="1" @checked($plan->limits[$key] ?? false) class="size-4 rounded accent-primary">{{ $label }}</label>
                        @endforeach
                        <label class="flex items-center gap-2"><input type="checkbox" name="prices_include_vat" value="1" @checked($plan->prices_include_vat) class="size-4 rounded accent-primary">Prices include VAT</label>
                        @unless ($plan->isFree())
                            <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($plan->is_active) class="size-4 rounded accent-primary">On sale</label>
                        @endunless
                    </fieldset>
                    <div class="col-span-2"><x-button type="submit" variant="primary" size="sm">Save {{ $plan->name }}</x-button></div>
                </form>
            </x-card>
            </x-tab-panel>
        @endforeach
    </div>
</x-layouts.dashboard>
