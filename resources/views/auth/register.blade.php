<x-layouts.showcase variant="register" title="Create your account">
    <h1 class="text-center text-3xl font-bold tracking-tight text-ink">Create your account</h1>
    <p class="mt-2 text-center text-sm">Start on the Free plan. Upgrade whenever you need more.</p>

    <form method="POST" action="{{ route('register.store') }}" class="mt-8 flex flex-col gap-4">
        @csrf
        <x-form.field name="name" label="Your name" autocomplete="name" required autofocus />
        <x-form.field name="email" label="Email" type="email" autocomplete="username" required />
        @error('email')
            <p class="-mt-2 text-xs"><a href="{{ route('login') }}" class="font-medium text-primary hover:underline">Sign in</a> · <a href="{{ route('password.request') }}" class="font-medium text-primary hover:underline">Reset your password</a></p>
        @enderror
        <x-form.field name="organisation" label="Organisation or team name" autocomplete="organization" required hint="Your boards live under this name. You can invite people later." />
        <x-form.field name="password" label="Password" type="password" autocomplete="new-password" required hint="At least 8 characters." />
        <x-form.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
        <x-button size="lg" type="submit" variant="primary" class="mt-1 w-full">Create account</x-button>
    </form>

    <p class="mt-6 text-center text-xs">Already have an account? <a href="{{ route('login') }}" class="font-medium text-primary hover:underline">Sign in</a></p>
    <p class="mt-4 text-center text-xs">
        <a href="{{ route('home') }}" class="font-medium text-ink-muted hover:text-ink" data-home-link>&larr; Back to the home page</a>
    </p>
</x-layouts.showcase>
