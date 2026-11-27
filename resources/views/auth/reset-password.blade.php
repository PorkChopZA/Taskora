<x-layouts.guest title="Choose a new password">
    <h1 class="text-xl font-semibold text-ink">Choose a new password</h1>
    <p class="mt-1 text-sm">You'll be signed in, and signed out everywhere else.</p>

    <form method="POST" action="{{ route('password.store') }}" class="mt-6 flex flex-col gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-form.field name="email" label="Email" type="email" :value="$email" autocomplete="username" required />
        <x-form.field name="password" label="New password" type="password" autocomplete="new-password" required autofocus hint="At least 8 characters." />
        <x-form.field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
        <x-button size="lg" type="submit" variant="primary" class="w-full">Change password and sign in</x-button>
    </form>

    @error('email')
        <p class="mt-4 text-center text-xs"><a href="{{ route('password.request') }}" class="font-medium text-primary hover:underline">Ask for a new link</a></p>
    @enderror
</x-layouts.guest>
