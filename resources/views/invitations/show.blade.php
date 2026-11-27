<x-layouts.guest title="Join {{ $invitation->client->name }}">
    <h1 class="text-xl font-semibold text-ink">Join {{ $invitation->client->name }}</h1>
    <p class="mt-1 text-sm">
        {{ $invitation->inviter?->name ?? 'Someone' }} invited <span class="font-medium text-ink">{{ $invitation->email }}</span>
        as {{ $invitation->role === App\Enums\Role::Admin ? 'an administrator' : 'a member' }}.
    </p>

    @switch($state)
        @case('accept')
            <form method="POST" action="{{ route('invitations.accept', $token) }}" class="mt-6">
                @csrf
                <x-button size="lg" type="submit" variant="primary" class="w-full">Accept and open {{ $invitation->client->name }}</x-button>
            </form>
            @break

        @case('wrong-account')
            <p class="mt-6 rounded-lg bg-warning-soft px-3 py-2 text-xs text-ink">
                You're signed in as {{ auth()->user()->email }}, but this invitation is for {{ $invitation->email }}. Sign out, then open the link again.
            </p>
            <form method="POST" action="{{ route('logout') }}" class="mt-4">
                @csrf
                <x-button size="lg" type="submit" class="w-full">Sign out</x-button>
            </form>
            @break

        @case('sign-in')
            <p class="mt-6 text-sm">You already have a {{ config('app.name') }} account. Sign in with it to accept.</p>
            <x-button size="lg" :href="route('login')" variant="primary" class="mt-4 w-full">Sign in to accept</x-button>
            @break

        @default
            <p class="mt-6 text-sm">Create your account to accept.</p>
            <form method="POST" action="{{ route('invitations.accept', $token) }}" class="mt-4 flex flex-col gap-4">
                @csrf
                <x-form.field name="name" label="Your name" autocomplete="name" required autofocus />
                <x-form.field name="password" label="Password" type="password" autocomplete="new-password" required hint="At least 8 characters." />
                <x-form.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
                <x-button size="lg" type="submit" variant="primary" class="mt-1 w-full">Create account and join</x-button>
            </form>
    @endswitch
</x-layouts.guest>
