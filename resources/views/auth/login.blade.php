<x-layouts.guest title="Sign in">
    <h1 class="text-xl font-semibold">Sign in</h1>
    <p class="mt-1 text-sm text-zinc-500">Sign in to your {{ config('app.name') }} account.</p>

    <form method="POST" action="{{ route('login.store') }}" class="mt-6 flex flex-col gap-5">
        @csrf

        <div class="flex flex-col gap-1.5">
            <label for="email" class="text-sm font-medium">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                @class([
                    'rounded-lg border bg-white px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20',
                    'border-red-500' => $errors->has('email'),
                    'border-zinc-300' => ! $errors->has('email'),
                ])
                @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')
                <p id="email-error" class="text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="password" class="text-sm font-medium">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required
                @class([
                    'rounded-lg border bg-white px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20',
                    'border-red-500' => $errors->has('password'),
                    'border-zinc-300' => ! $errors->has('password'),
                ])
                @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            @error('password')
                <p id="password-error" class="text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="remember" value="1" class="size-4 rounded accent-indigo-600" @checked(old('remember'))>
            Keep me signed in on this computer
        </label>

        <button type="submit" class="mt-1 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">
            Sign in
        </button>
    </form>
</x-layouts.guest>
