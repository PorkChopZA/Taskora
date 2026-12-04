<x-layouts.dashboard title="Members · {{ $client->name }}">
    <x-slot:leading>
        <x-page-heading title="Members" :subtitle="$client->name" icon="user-group" />
    </x-slot:leading>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    @error('membership')
        <p role="alert" class="mb-4 flex items-center gap-2 rounded-lg bg-danger-soft px-3 py-2 text-xs font-medium text-danger">
            <x-icon name="exclamation-triangle" class="size-4" />
            {{ $message }}
        </p>
    @enderror

    <div class="grid gap-4 lg:grid-cols-[1fr_320px] lg:items-start">
        <div class="flex flex-col gap-4">
            <x-card title="People" icon="user-group">
                <ul class="divide-y divide-line">
                    @foreach ($memberships as $membership)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="flex min-w-0 items-center gap-2">
                                <x-avatar :name="$membership->user->name" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-ink">
                                        {{ $membership->user->name }}
                                        @if ($membership->user->is(auth()->user()))
                                            <span class="text-xs font-normal text-ink-muted">(you)</span>
                                        @endif
                                    </p>
                                    <p class="truncate text-xs">{{ $membership->user->email }}</p>
                                    <p class="mt-0.5" data-member-two-factor>
                                        @if ($membership->user->hasTwoFactorEnabled())
                                            <x-chip tone="success">2FA on</x-chip>
                                        @else
                                            <x-chip tone="warning">2FA off</x-chip>
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <form method="POST" action="{{ route('client.members.update', $membership) }}" class="flex items-center gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <label for="role-{{ $membership->id }}" class="sr-only">Role for {{ $membership->user->name }}</label>
                                    <select id="role-{{ $membership->id }}" name="role" class="h-9 rounded-lg border border-line bg-white px-2 text-xs text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                                        @foreach ($roles as $role)
                                            <option value="{{ $role->value }}" @selected($membership->role === $role)>{{ $role->label() }}</option>
                                        @endforeach
                                    </select>
                                    <x-button type="submit" size="sm">Save<span class="sr-only"> role for {{ $membership->user->name }}</span></x-button>
                                </form>

                                @if ($membership->user->two_factor_secret !== null && Gate::allows('reset-two-factor', $membership))
                                    <form method="POST" action="{{ route('client.members.two-factor.destroy', $membership) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" size="sm">Reset 2FA<span class="sr-only"> for {{ $membership->user->name }}</span></x-button>
                                    </form>
                                @endif

                                <form method="POST" action="{{ route('client.members.destroy', $membership) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-button type="submit" variant="icon" title="Remove {{ $membership->user->name }}" class="text-danger">
                                        <x-icon name="x-mark" class="size-4" />
                                        <span class="sr-only">Remove {{ $membership->user->name }}</span>
                                    </x-button>
                                </form>
                            </div>

                            @if ($membership->isAdmin())
                                <p class="basis-full text-xs">Reports: all (administrators open every report)</p>
                            @else
                                <form method="POST" action="{{ route('client.members.reports.update', $membership) }}" class="flex basis-full flex-wrap items-center gap-x-4 gap-y-2" data-member-reports>
                                    @csrf
                                    @method('PUT')
                                    <span class="text-xs font-medium text-ink">Reports</span>
                                    @foreach ($reports as $report)
                                        <label class="flex items-center gap-2 text-xs text-ink">
                                            <input type="checkbox" name="reports[]" value="{{ $report->value }}" @checked(in_array($report, $reportsByUser->get($membership->user_id, []), true)) class="size-4 rounded accent-primary">
                                            {{ $report->label() }}
                                        </label>
                                    @endforeach
                                    <x-button type="submit" size="sm">Save<span class="sr-only"> reports for {{ $membership->user->name }}</span></x-button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-card>

            <x-card title="Pending invitations" icon="clock">
                @if ($invitations->isEmpty())
                    <p class="text-xs">No pending invitations.</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($invitations as $invitation)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-ink">{{ $invitation->email }}</p>
                                    <p class="text-xs">{{ $invitation->role->label() }} · expires <x-time :at="$invitation->expires_at" format="j M Y" /></p>
                                    @if ($invitation->role === App\Enums\Role::Member)
                                        <p class="truncate text-xs">Boards: {{ $invitation->boards->isEmpty() ? 'none yet' : $invitation->boards->pluck('name')->join(', ') }}</p>
                                    @endif
                                </div>
                                <div class="flex items-center gap-2">
                                    <form method="POST" action="{{ route('client.invitations.resend', $invitation) }}">
                                        @csrf
                                        <x-button type="submit" size="sm">Resend<span class="sr-only"> to {{ $invitation->email }}</span></x-button>
                                    </form>
                                    <form method="POST" action="{{ route('client.invitations.destroy', $invitation) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" size="sm" class="text-danger">Revoke<span class="sr-only"> invitation for {{ $invitation->email }}</span></x-button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        <div class="flex flex-col gap-4">
        <x-card title="Two-factor authentication" icon="shield-check" data-client-two-factor>
            <form method="POST" action="{{ route('client.members.two-factor.update') }}" class="flex flex-col gap-3">
                @csrf
                @method('PUT')
                <label class="flex items-start gap-2 text-sm text-ink">
                    <input type="hidden" name="requires_two_factor" value="0">
                    <input type="checkbox" name="requires_two_factor" value="1" @checked($client->requires_two_factor) class="mt-0.5 size-4 rounded accent-primary">
                    Require two-factor authentication for everyone in {{ $client->name }}
                </label>
                <p class="text-xs">Members without it set it up the next time they open a page. Administrators always need it.</p>
                <div>
                    <x-button type="submit" size="sm">Save</x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Invite someone" icon="plus">
            @if ($memberLimitMessage)
                <p class="text-xs" data-member-limit>{{ $memberLimitMessage }}</p>
                <x-button :href="route('client.plan.show')" size="sm" class="mt-3">See plans</x-button>
            @else
            <form method="POST" action="{{ route('client.invitations.store') }}" class="flex flex-col gap-4">
                @csrf
                <x-form.field name="email" label="Email" type="email" autocomplete="off" required />
                <div class="flex flex-col gap-1.5">
                    <label for="invite-role" class="text-xs font-medium text-ink">Role</label>
                    <select id="invite-role" name="role" class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                        @foreach ($roles as $role)
                            <option value="{{ $role->value }}" @selected(old('role', App\Enums\Role::Member->value) === $role->value)>{{ $role->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <fieldset class="flex flex-col gap-1.5">
                    <legend class="mb-1.5 text-xs font-medium text-ink">Boards they can see</legend>
                    @forelse ($boards as $board)
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input type="checkbox" name="boards[]" value="{{ $board->id }}" @checked(in_array($board->id, old('boards', []), true)) class="size-4 rounded accent-primary">
                            {{ $board->name }}
                        </label>
                    @empty
                        <p class="text-xs">{{ $client->name }} has no boards yet.</p>
                    @endforelse
                    <p class="text-xs">Administrators see every board. You can change a member's access later in each board's Settings.</p>
                    @error('boards')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                    @error('boards.*')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </fieldset>
                <x-button type="submit" variant="primary">Send invitation</x-button>
                <p class="text-xs">The link works once and expires after {{ App\Models\Invitation::EXPIRES_AFTER_DAYS }} days.</p>
            </form>
            @endif
        </x-card>
        </div>
    </div>
</x-layouts.dashboard>
