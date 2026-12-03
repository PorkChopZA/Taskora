<x-layouts.dashboard :title="$client->name">
    <x-slot:leading>
        <x-page-heading :title="$client->name" subtitle="Platform administration" icon="building-storefront" />
    </x-slot:leading>

    <x-slot:actions>
        <x-button :href="route('admin.clients.index')">All clients</x-button>
    </x-slot:actions>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <div class="flex max-w-xl flex-col gap-4">
        <x-card title="Client details" icon="building-storefront">
            <form method="POST" action="{{ route('admin.clients.update', $client) }}" class="flex flex-col gap-4">
                @csrf
                @method('PUT')

                @include('admin.clients.form', ['client' => $client])

                <div>
                    <x-button type="submit" variant="primary">Save changes</x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Administrators" icon="user-group">
            @if ($administrators->isEmpty() && $invitations->isEmpty())
                <p class="mb-4 text-xs">This client has no administrator yet. Invite someone from the client to manage it.</p>
            @endif

            @if ($administrators->isNotEmpty())
                <ul class="mb-4 divide-y divide-line">
                    @foreach ($administrators as $membership)
                        <li class="flex items-center gap-2 py-2 first:pt-0">
                            <x-avatar :name="$membership->user->name" />
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-ink">{{ $membership->user->name }}</p>
                                <p class="truncate text-xs">{{ $membership->user->email }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($invitations->isNotEmpty())
                <p class="mb-2 text-xs text-ink-subtle">Pending invitations</p>
                <ul class="mb-4 divide-y divide-line">
                    @foreach ($invitations as $invitation)
                        <li class="flex items-center justify-between gap-2 py-2">
                            <div class="min-w-0">
                                <p class="truncate text-sm text-ink">{{ $invitation->email }}</p>
                                <p class="text-xs">{{ $invitation->role->label() }} · expires <x-time :at="$invitation->expires_at" format="j M Y" /></p>
                            </div>
                            <form method="POST" action="{{ route('admin.clients.invitations.destroy', [$client, $invitation]) }}">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" size="sm" class="text-danger">Revoke<span class="sr-only"> invitation for {{ $invitation->email }}</span></x-button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form method="POST" action="{{ route('admin.clients.invitations.store', $client) }}" class="flex flex-col gap-3">
                @csrf
                <div class="flex flex-col gap-1.5">
                    <label for="invite-email" class="text-xs font-medium text-ink">Invite an administrator</label>
                    <div class="flex gap-2">
                        <input id="invite-email" name="email" type="email" required autocomplete="off" value="{{ $errors->invitation->any() ? old('email') : '' }}"
                            @if ($errors->invitation->has('email')) aria-invalid="true" aria-describedby="invite-email-error" @endif
                            @class([
                                'h-9 w-full rounded-lg border bg-white px-2.5 text-sm text-ink outline-none focus:ring-2',
                                'border-line focus:border-primary focus:ring-primary/20' => ! $errors->invitation->has('email'),
                                'border-danger focus:border-danger focus:ring-danger/20' => $errors->invitation->has('email'),
                            ])>
                        <x-button type="submit" variant="primary">Send</x-button>
                    </div>
                    @if ($errors->invitation->has('email'))
                        <p id="invite-email-error" class="text-xs text-danger">{{ $errors->invitation->first('email') }}</p>
                    @endif
                    <p class="text-xs">Sending again to the same email replaces the earlier link.</p>
                </div>
            </form>

            @unless ($client->isSuspended())
                <p class="mt-4 text-xs"><a href="{{ route('client.home', $client) }}" class="font-medium text-primary hover:underline">Open {{ $client->name }}</a> as a platform administrator.</p>
            @else
                <p class="mt-4 text-xs"><a href="{{ route('client.home', $client) }}" class="font-medium text-primary hover:underline">Open {{ $client->name }}</a> as a platform administrator (its members can't while it's suspended).</p>
            @endunless
        </x-card>

        {{-- Setting a plan by hand (ADR-33) uses the Billing page's route; it ends any PayFast subscription. --}}
        <x-card title="Plan" icon="credit-card">
            <div class="flex flex-wrap items-start justify-between gap-3" data-admin-client-plan>
                <div class="space-y-1">
                    <p class="text-sm font-medium text-ink">
                        {{ $plan->name }}
                        @if ($subscription)
                            <x-chip :tone="$subscription->status->tone()">{{ $subscription->isEnding() ? 'Ending' : $subscription->status->label() }}</x-chip>
                        @endif
                    </p>
                    <p class="text-xs">
                        @if (! $subscription)
                            No paid plan.
                        @elseif ($subscription->isPayFast())
                            Paid through PayFast, {{ Str::lower($subscription->billing_period->label()) }}@if ($subscription->current_period_ends_at), until <x-time :at="$subscription->current_period_ends_at" format="j M Y" />@endif.
                        @else
                            Set by hand.
                        @endif
                    </p>
                </div>
                <dl class="grid grid-cols-[auto_auto] gap-x-4 gap-y-1 text-xs">
                    <dt>Active boards</dt>
                    <dd class="font-medium text-ink">{{ $boardCount }} of {{ $maxBoards ?? 'unlimited' }}</dd>
                    <dt>People and invitations</dt>
                    <dd class="font-medium text-ink">{{ $peopleCount }} of {{ $memberCapacity ?? 'unlimited' }}</dd>
                </dl>
            </div>

            <form method="POST" action="{{ route('admin.clients.plan.update', $client) }}" class="mt-4 flex flex-col gap-3" data-admin-client-plan-form>
                @csrf
                @method('PUT')
                <div class="flex flex-wrap items-end gap-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="client-plan" class="text-xs font-medium text-ink">Set plan</label>
                        <select id="client-plan" name="plan" class="h-9 rounded-lg border border-line bg-white px-2.5 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                            @foreach ($plans as $option)
                                <option value="{{ $option->code }}" @selected(old('plan', $plan->code) === $option->code)>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="client-plan-members" class="text-xs font-medium text-ink">Members (Team)</label>
                        <input id="client-plan-members" type="number" name="members" min="1" max="1000" value="{{ old('members', $subscription?->members ?? 3) }}" class="h-9 w-24 rounded-lg border border-line bg-white px-2.5 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                    </div>
                    <x-button type="submit" variant="primary">Set plan</x-button>
                </div>
                @if ($errors->has('plan') || $errors->has('members'))
                    <p class="text-xs text-danger">{{ $errors->first('plan') ?: $errors->first('members') }}</p>
                @endif
                <p class="text-xs">
                    A plan set by hand has no end date and no charge. Use it for clients who pay another way, or to fix a plan. Choosing Free removes the paid plan; nothing is deleted.
                    @if ($subscription?->isPayFast())
                        <span class="font-medium text-danger">{{ $client->name }} pays through PayFast: setting a plan here stops PayFast charging them.</span>
                    @endif
                </p>
            </form>
        </x-card>

        <x-card title="Status" icon="shield-check">
            @if ($client->isSuspended())
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="space-y-1">
                        <x-chip tone="danger">Suspended</x-chip>
                        <p class="text-xs">Suspended on <x-time :at="$client->suspended_at" />. Its members can't open any of its pages.</p>
                    </div>
                    <form method="POST" action="{{ route('admin.clients.suspension.destroy', $client) }}">
                        @csrf
                        @method('DELETE')
                        <x-button type="submit">Restore client</x-button>
                    </form>
                </div>
            @else
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="space-y-1">
                        <x-chip tone="success">Active</x-chip>
                        <p class="text-xs">Suspending a client stops its members from opening any of its pages. Nothing is deleted.</p>
                    </div>
                    <form method="POST" action="{{ route('admin.clients.suspension.store', $client) }}">
                        @csrf
                        <x-button type="submit" class="text-danger">Suspend client</x-button>
                    </form>
                </div>
            @endif
        </x-card>
    </div>
</x-layouts.dashboard>
