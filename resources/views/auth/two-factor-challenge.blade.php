<x-layouts.guest title="Two-factor authentication">
    <h1 class="text-xl font-semibold text-ink">Two-factor authentication</h1>
    <p class="mt-1 text-sm">Enter the 6-digit code from your authenticator app to finish signing in.</p>

    @if (session('status'))
        <x-alert class="mt-4">{{ session('status') }}</x-alert>
    @endif

    <form method="POST" action="{{ route('two-factor.challenge.store') }}" class="mt-6 flex flex-col gap-4" data-two-factor-code>
        @csrf
        <x-form.field name="code" label="Authentication code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required :autofocus="! $errors->has('recovery_code')" />
        <x-button size="lg" type="submit" variant="primary" class="w-full">Sign in</x-button>
    </form>

    <details class="mt-6 text-sm" @if ($errors->has('recovery_code')) open @endif>
        <summary class="cursor-pointer text-xs font-medium text-primary">Can't use your app? Use a recovery code</summary>
        <form method="POST" action="{{ route('two-factor.challenge.store') }}" class="mt-4 flex flex-col gap-4" data-two-factor-recovery>
            @csrf
            <x-form.field name="recovery_code" label="Recovery code" autocomplete="off" required hint="Each recovery code works once." />
            <x-button type="submit" class="w-full">Sign in with a recovery code</x-button>
        </form>
        <p class="mt-3 text-xs">Lost your phone and your recovery codes? Ask an administrator in your organisation to reset two-factor authentication for you.</p>
    </details>

    <p class="mt-6 text-center text-xs"><a href="{{ route('login') }}" class="font-medium text-primary hover:underline">Back to sign in</a></p>
</x-layouts.guest>
