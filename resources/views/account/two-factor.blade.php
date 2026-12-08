<x-layouts.dashboard title="Two-factor authentication">
    <x-slot:leading>
        <x-page-heading title="Two-factor authentication" subtitle="Your account" icon="shield-check" />
    </x-slot:leading>

    <x-slot:actions>
        <x-button :href="route('account.edit')">Your account</x-button>
    </x-slot:actions>

    @if (session('status'))
        <x-alert class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <div class="flex max-w-xl flex-col gap-4">
        @if ($recoveryCodes)
            <x-card title="Your recovery codes" icon="key" data-two-factor-recovery-codes>
                <p class="text-xs">If you lose your phone, sign in with one of these codes instead. Each works once. Save them in a password manager or print them: they won't be shown again.</p>
                <ul class="mt-4 grid grid-cols-2 gap-2 rounded-lg bg-surface-muted p-3 font-mono text-sm text-ink">
                    @foreach ($recoveryCodes as $code)
                        <li>{{ $code }}</li>
                    @endforeach
                </ul>
            </x-card>
        @endif

        <x-card title="Authenticator app" icon="shield-check">
            @if ($user->hasTwoFactorEnabled())
                <div class="flex flex-col gap-1" data-two-factor-status="on">
                    <p><x-chip tone="success">On</x-chip></p>
                    <p class="text-xs">Since <x-time :at="$user->two_factor_confirmed_at" format="j M Y" />. When you sign in, you'll be asked for a code from your authenticator app. You have {{ $recoveryCodesLeft }} unused recovery {{ Str::plural('code', $recoveryCodesLeft) }}.</p>
                </div>
            @elseif ($settingUp)
                <div class="flex flex-col gap-4" data-two-factor-status="setting-up">
                    <ol class="list-decimal space-y-1 pl-4 text-xs">
                        <li>Open an authenticator app on your phone, such as Google Authenticator, Microsoft Authenticator or 1Password.</li>
                        <li>Scan this QR code, or type the key below.</li>
                        <li>Enter the 6-digit code the app shows.</li>
                    </ol>
                    <div class="flex flex-wrap items-center gap-4">
                        <div class="rounded-lg border border-line bg-white p-2" role="img" aria-label="QR code to add {{ config('app.name') }} to your authenticator app">{!! $qrCode !!}</div>
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-ink">Setup key</p>
                            <p class="font-mono text-sm break-all text-ink" data-two-factor-secret>{{ trim(chunk_split($secret, 4, ' ')) }}</p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('account.two-factor.confirm') }}" class="flex flex-col gap-4">
                        @csrf
                        @method('PUT')
                        <x-form.field name="code" label="Code from the app" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required autofocus />
                        <div class="flex flex-wrap gap-2">
                            <x-button type="submit" variant="primary">Turn on</x-button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('account.two-factor.destroy') }}">
                        @csrf
                        @method('DELETE')
                        <x-button type="submit" size="sm">Cancel setup</x-button>
                    </form>
                </div>
            @else
                <div class="flex flex-col gap-4" data-two-factor-status="off">
                    <p><x-chip>Off</x-chip></p>
                    <p class="text-xs">
                        Two-factor authentication asks for a code from an app on your phone as well as your password, so a stolen password isn't enough to get in.
                        @if ($required)
                            <span class="font-medium text-ink">Your role or your organisation requires it.</span>
                        @endif
                    </p>
                    <form method="POST" action="{{ route('account.two-factor.store') }}" class="flex flex-col gap-4">
                        @csrf
                        <x-form.field name="current_password" label="Your password" type="password" autocomplete="current-password" required />
                        <div>
                            <x-button type="submit" variant="primary">Set up two-factor authentication</x-button>
                        </div>
                    </form>
                </div>
            @endif
        </x-card>

        @if ($user->hasTwoFactorEnabled())
            <x-card title="Recovery codes" icon="key">
                <form method="POST" action="{{ route('account.two-factor.recovery-codes') }}" class="flex flex-col gap-4">
                    @csrf
                    <p class="text-xs">Make new recovery codes if you've used most of them or think someone else has seen them. The old ones stop working.</p>
                    <x-form.field name="current_password" id="recovery-current-password" bag="recoveryCodes" label="Your password" type="password" autocomplete="current-password" required />
                    <div>
                        <x-button type="submit">Make new recovery codes</x-button>
                    </div>
                </form>
            </x-card>

            <x-card title="Change or clear" icon="x-mark" data-two-factor-clear>
                <form method="POST" action="{{ route('account.two-factor.destroy') }}" class="flex flex-col gap-4">
                    @csrf
                    @method('DELETE')
                    <p class="text-xs">
                        Clear two-factor authentication to move to a new phone or authenticator app. Your other devices will be signed out.
                        @if ($required)
                            <span class="font-medium text-ink">Your role or your organisation requires it, so you'll set up your app again straight away.</span>
                        @else
                            Signing in will need only your password until you set it up again.
                        @endif
                    </p>
                    <x-form.field name="current_password" id="clear-current-password" bag="clear" label="Your password" type="password" autocomplete="current-password" required />
                    <x-form.field name="two_factor_code" id="clear-two-factor-code" bag="clear" label="Code from the app, or a recovery code" autocomplete="one-time-code" maxlength="40" required />
                    <div>
                        <x-button type="submit" class="text-danger">Clear two-factor authentication</x-button>
                    </div>
                </form>
            </x-card>
        @endif
    </div>
</x-layouts.dashboard>
