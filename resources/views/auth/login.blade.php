<x-layouts.showcase variant="login" title="Sign in">
    <h1 class="text-center text-3xl font-bold tracking-tight text-ink">Welcome back</h1>
    <p class="mt-2 text-center text-sm">Sign in to your {{ config('app.name') }} account.</p>

    <form method="POST" action="{{ route('login.store') }}" class="mt-8 flex flex-col gap-5">
        @csrf

        <div class="flex flex-col gap-1.5">
            <label for="email" class="text-sm font-medium text-ink">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                @class([
                    'rounded-lg border bg-white px-3 py-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20',
                    'border-danger' => $errors->has('email'),
                    'border-line' => ! $errors->has('email'),
                ])
                @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')
                <p id="email-error" class="text-sm text-danger">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="password" class="text-sm font-medium text-ink">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required
                @class([
                    'rounded-lg border bg-white px-3 py-2 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-primary/20',
                    'border-danger' => $errors->has('password'),
                    'border-line' => ! $errors->has('password'),
                ])
                @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            @error('password')
                <p id="password-error" class="text-sm text-danger">{{ $message }}</p>
            @enderror
        </div>

        <p class="-mt-3 text-right text-xs"><a href="{{ route('password.request') }}" class="font-medium text-primary hover:underline">Forgot your password?</a></p>

        <label class="flex items-center gap-2 text-sm text-ink">
            <input type="checkbox" name="remember" value="1" class="size-4 rounded accent-primary" @checked(old('remember'))>
            Keep me signed in on this computer
        </label>

        <x-button size="lg" type="submit" variant="primary" class="mt-1 w-full">Sign in</x-button>
    </form>

    <p class="mt-6 text-center text-xs">New to {{ config('app.name') }}? <a href="{{ route('register') }}" class="font-medium text-primary hover:underline">Create an account</a></p>
    <p class="mt-4 text-center text-xs">
        <a href="{{ route('home') }}" class="font-medium text-ink-muted hover:text-ink" data-home-link>&larr; Back to the home page</a>
    </p>
</x-layouts.showcase>
