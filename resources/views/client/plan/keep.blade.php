{{-- Settings → Plan → Keep (ADR-34): an over-limit client chooses the boards and members it keeps on its plan. --}}
<x-layouts.dashboard title="Choose what to keep · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading title="Choose what to keep" :subtitle="$client->name" icon="credit-card" />
    </x-slot:leading>

    @foreach (['keep', 'boards', 'members'] as $field)
        @error($field)
            <p role="alert" class="mb-4 flex items-center gap-2 rounded-lg bg-danger-soft px-3 py-2 text-xs font-medium text-danger">
                <x-icon name="exclamation-triangle" class="size-4" />
                {{ $message }}
            </p>
        @enderror
    @endforeach

    <div class="flex max-w-3xl flex-col gap-4">
        <x-card title="{{ $plan->name }} plan" icon="credit-card">
            <div class="flex flex-col gap-2 text-sm">
                <p>
                    {{ $client->name }} has more than {{ $plan->name }} allows. Choose what to keep using.
                    Everything else stays, read-only: nothing is deleted, and moving to a bigger plan makes it all usable again.
                </p>
                @if (! $hasValidNomination)
                    <p class="font-medium text-danger" data-keep-required>Until you choose, every board and member is read-only.</p>
                @endif
                @if ($nextNominationAt)
                    <p class="font-medium text-warning" data-keep-wait>
                        You can change this again on <x-time :at="$nextNominationAt" format="j M Y" />, or now by
                        <a href="{{ route('client.plan.show') }}" class="underline">moving to a bigger plan</a>.
                    </p>
                @else
                    <p class="text-xs">You can change this once every {{ App\Billing\PlanLimits::NOMINATION_DAYS }} days.</p>
                @endif
            </div>
        </x-card>

        <form method="POST" action="{{ route('client.plan.keep.update') }}" class="flex flex-col gap-4" data-keep-form>
            @csrf
            @method('PUT')

            @if ($chooseBoards)
                <x-card title="Boards: keep up to {{ $maxBoards }}" icon="folder">
                    <ul class="flex flex-col divide-y divide-line">
                        @foreach ($boards as $board)
                            <li>
                                <label class="flex items-center gap-3 py-2 text-sm text-ink">
                                    <input type="checkbox" name="boards[]" value="{{ $board->id }}" class="size-4 rounded accent-primary" @checked(in_array($board->id, old('boards', $hasValidNomination && $board->kept_at ? [$board->id] : []), true)) @disabled($nextNominationAt)>
                                    <span class="flex size-7 shrink-0 items-center justify-center rounded-lg {{ $board->iconTileClasses() }}"><x-icon :name="$board->icon->value" class="size-4" /></span>
                                    <span class="truncate">{{ $board->name }}</span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            @if ($chooseMembers)
                <x-card title="Members: keep up to {{ $capacity }}" icon="users">
                    <p class="mb-2 text-xs">Members you don't keep can still sign in and read their boards, but can't change anything. Keep at least one administrator.</p>
                    <ul class="flex flex-col divide-y divide-line">
                        @foreach ($memberships as $membership)
                            <li>
                                <label class="flex items-center gap-3 py-2 text-sm text-ink">
                                    <input type="checkbox" name="members[]" value="{{ $membership->user_id }}" class="size-4 rounded accent-primary" @checked(in_array($membership->user_id, old('members', $hasValidNomination && $membership->kept_at ? [$membership->user_id] : []), true)) @disabled($nextNominationAt)>
                                    <x-avatar :name="$membership->user->name" />
                                    <span class="truncate">{{ $membership->user->name }}@if ($membership->user->is(auth()->user())) (you)@endif</span>
                                    @if ($membership->isAdmin())
                                        <x-chip>Administrator</x-chip>
                                    @endif
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            @unless ($nextNominationAt)
                <div>
                    <x-button type="submit" variant="primary">Keep these</x-button>
                </div>
            @endunless
        </form>
    </div>
</x-layouts.dashboard>
