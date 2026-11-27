<x-layouts.guest title="Forgot your password?">
    <h1 class="text-xl font-semibold text-ink">Forgot your password?</h1>
    <p class="mt-1 text-sm">Enter your email and we'll send you a link to choose a new one.</p>

    @if (session('status'))
        <x-alert class="mt-4">{{ session('status') }}</x-alert>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 flex flex-col gap-4">
        @csrf
        <x-form.field name="email" label="Email" type="email" autocomplete="username" required autofocus />
        <x-button size="lg" type="submit" variant="primary" class="w-full">Email me a reset link</x-button>
    </form>

    <p class="mt-6 text-center text-xs"><a href="{{ route('login') }}" class="font-medium text-primary hover:underline">Back to sign in</a></p>
</x-layouts.guest>
