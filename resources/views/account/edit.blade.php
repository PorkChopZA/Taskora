<x-layouts.dashboard title="Your account">
    <x-slot:leading>
        <x-avatar :name="$user->name" size="lg" />
        <div class="min-w-0">
            <h1 class="truncate text-sm font-semibold text-ink">Your account</h1>
            <p class="truncate text-xs font-medium text-ink-muted">{{ $user->email }}</p>
        </div>
    </x-slot:leading>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <div class="grid max-w-4xl gap-4 lg:grid-cols-2 lg:items-start">
        <x-card title="Your details" icon="users">
            <form method="POST" action="{{ route('account.update') }}" class="flex flex-col gap-4">
                @csrf
                @method('PUT')
                <x-form.field name="name" label="Name" :value="$user->name" autocomplete="name" required />

                <div class="flex flex-col gap-1.5">
                    <label for="timezone" class="text-xs font-medium text-ink">Time zone</label>
                    <select id="timezone" name="timezone" aria-describedby="timezone-hint" class="h-9 rounded-lg border border-line bg-white px-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20">
                        @foreach ($timezones as $region => $zones)
                            <optgroup label="{{ $region }}">
                                @foreach ($zones as $zone)
                                    <option value="{{ $zone }}" @selected(old('timezone', $user->timezone) === $zone)>{{ str_replace('_', ' ', $zone) }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <p id="timezone-hint" class="text-xs">Times, "today" and "overdue" follow this zone. It's now <x-time :at="now()" format="H:i" /> for you.</p>
                    @error('timezone')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <x-button type="submit" variant="primary">Save details</x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Password" icon="key">
            <form method="POST" action="{{ route('account.password.update') }}" class="flex flex-col gap-4">
                @csrf
                @method('PUT')
                <x-form.field name="current_password" label="Current password" type="password" autocomplete="current-password" required />
                <x-form.field name="password" label="New password" type="password" autocomplete="new-password" required hint="At least 8 characters. Your other devices will be signed out." />
                <x-form.field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
                <div>
                    <x-button type="submit">Change password</x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Two-factor authentication" icon="shield-check" data-account-two-factor>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-1">
                    @if ($user->hasTwoFactorEnabled())
                        <x-chip tone="success">On</x-chip>
                        <p class="text-xs">Signing in asks for a code from your authenticator app.</p>
                    @else
                        <x-chip>Off</x-chip>
                        <p class="text-xs">Ask for a code from an app on your phone as well as your password.</p>
                    @endif
                </div>
                <x-button :href="route('account.two-factor.show')" size="sm">{{ $user->hasTwoFactorEnabled() ? 'Manage' : 'Set up' }}</x-button>
            </div>
        </x-card>
    </div>
</x-layouts.dashboard>
