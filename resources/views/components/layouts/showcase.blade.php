{{--
    Sign-in and sign-up pages (ADR-35), laid out like i2wS's showcase: floating shapes on a teal background, an
    illustration and headline on the left (wide screens only) and the form card on the right. The brand links back
    to the landing page. Other guest pages keep x-layouts.guest.
    Both pages use the landing page's hero illustration (public/images/landing/hero.jpg).
--}}
@props(['variant', 'title' => null])

@php
    $showcases = [
        'login' => [
            'image' => ['src' => 'images/landing/hero.jpg', 'width' => 1376, 'height' => 768, 'alt' => 'Illustration: a team lead moving a card across a Kanban board'],
            'headline' => 'Plan, track and',
            'highlight' => 'finish together',
            'text' => 'Boards, cards, checklists and reports, so everyone knows what is next and what is done.',
            'aside' => ['question' => 'New to '.config('app.name').'?', 'label' => 'Create an account', 'href' => route('register')],
        ],
        'register' => [
            'image' => ['src' => 'images/landing/hero.jpg', 'width' => 1376, 'height' => 768, 'alt' => 'Illustration: a team lead moving a card across a Kanban board'],
            'headline' => 'Your team\'s boards,',
            'highlight' => 'ready in a minute',
            'text' => 'Free for one person and one board. Upgrade when your team grows; nothing is ever deleted when you change plan.',
            'aside' => ['question' => 'Already have an account?', 'label' => 'Sign in', 'href' => route('login')],
        ],
    ];
    $showcase = $showcases[$variant];
@endphp

<x-layouts.app :title="$title">
    <div class="relative flex min-h-screen flex-col overflow-hidden bg-primary/10" data-showcase="{{ $variant }}">
        <div class="pointer-events-none absolute inset-y-0 right-0 w-3/5 bg-primary/15 [clip-path:polygon(30%_0,100%_0,100%_100%,0_100%)]" aria-hidden="true"></div>
        <x-showcase-backdrop :variant="$variant" />

        <header class="relative mx-auto flex w-full max-w-6xl items-center justify-between px-6 py-5">
            <a href="{{ route('home') }}" class="flex items-center gap-2" aria-label="{{ config('app.name') }} home page" data-brand-home>
                <x-brand-mark />
                <span class="text-base font-bold text-ink">{{ config('app.name') }}</span>
            </a>
            <p class="text-sm text-ink">
                <span class="hidden sm:inline">{{ $showcase['aside']['question'] }}&nbsp;</span>
                <a href="{{ $showcase['aside']['href'] }}" class="font-medium underline underline-offset-2 hover:text-primary" data-showcase-aside>{{ $showcase['aside']['label'] }}</a>
            </p>
        </header>

        {{-- Sign-up's waves run along the bottom, so its content stops above them. --}}
        <div @class([
            'relative mx-auto grid w-full max-w-6xl flex-1 items-center gap-12 px-6 pt-4 lg:grid-cols-2',
            'pb-16' => $variant === 'login',
            'pb-36 sm:pb-48' => $variant === 'register',
        ])>
            <section class="hidden flex-col items-center text-center lg:flex" data-showcase-intro>
                <img src="{{ asset($showcase['image']['src']) }}" width="{{ $showcase['image']['width'] }}" height="{{ $showcase['image']['height'] }}"
                    alt="{{ $showcase['image']['alt'] }}" class="w-full max-w-md rounded-card shadow-xl">
                <h2 class="mt-10 text-5xl leading-tight font-bold tracking-tight text-ink">
                    {{ $showcase['headline'] }}<br>
                    <span class="bg-white px-3 [box-decoration-break:clone]">{{ $showcase['highlight'] }}</span>
                </h2>
                <p class="mt-5 max-w-md text-lg text-ink">{{ $showcase['text'] }}</p>
                <a href="{{ route('home') }}" class="mt-6 inline-flex items-center gap-1.5 rounded-lg border border-ink/30 bg-white/70 px-4 py-2 text-sm font-medium text-ink hover:bg-white">
                    Learn more about {{ config('app.name') }}
                </a>
            </section>

            <main class="mx-auto w-full max-w-md">
                <div class="rounded-card bg-white px-6 py-10 shadow-2xl sm:px-10">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>
</x-layouts.app>
