{{--
    Public landing page (ADR-35): hero, features, plans and links to sign in and sign up.
    Images live in public/images/landing/: replace a file with one of the same name to change it.
--}}
@php
    $highlights = [
        [
            'image' => 'feature-boards.png',
            'width' => 1258,
            'height' => 757,
            'eyebrow' => 'Boards',
            'title' => 'See every piece of work at a glance',
            'text' => 'Organise work into boards and swimlanes, then drag cards from one stage to the next. A Done swimlane keeps finished work out of the way without losing it.',
            'points' => ['Swimlanes you name and reorder', 'Drag and drop for cards and checklist items', 'Archive and restore boards, swimlanes and cards'],
        ],
        [
            'image' => 'feature-cards.png',
            'width' => 1237,
            'height' => 757,
            'eyebrow' => 'Cards',
            'title' => 'Everything about a task in one place',
            'text' => 'Each card has a rich-text description, priority, labels, checklists, assignees and a conversation. Need input from a client or supplier? Send them the card by email and they can reply once, without an account. Every card gets a short ID, so you can type it in to jump straight to it.',
            'points' => ['Checklist templates for repeated work', 'Comments and a full activity history', 'Ask people outside your team for feedback on a card', 'Followers get emailed when something changes'],
        ],
        [
            'image' => 'feature-overview.png',
            'width' => 1244,
            'height' => 758,
            'eyebrow' => 'Your day',
            'title' => 'Know what needs you today',
            'text' => 'My tasks gathers everything assigned to you across boards. The calendar shows what is due, and the overview charts the work coming in.',
            'points' => ['My tasks across every board', 'Calendar of due dates', 'Incoming cards chart with filters'],
        ],
        [
            'image' => 'feature-reports.png',
            'width' => 1261,
            'height' => 763,
            'eyebrow' => 'Reports',
            'title' => 'Report on what got done',
            'text' => 'See which cards were completed and which are still open. Download the results, and choose which members can see each report.',
            'points' => ['Completed and open card reports', 'Downloads for your own analysis', 'Report access per member'],
        ],
    ];

    $features = [
        ['icon' => 'users', 'title' => 'Members and roles', 'text' => 'Invite people by email as administrators or members.'],
        ['icon' => 'shield-check', 'title' => 'Board access', 'text' => 'Choose who can see each board, and who administers it.'],
        ['icon' => 'flag', 'title' => 'Priorities and labels', 'text' => 'Flag what matters most and group cards your way.'],
        ['icon' => 'bell', 'title' => 'Notifications', 'text' => 'Email when you are assigned, or a card you follow changes.'],
        ['icon' => 'clock', 'title' => 'Your time zone', 'text' => 'Dates and times shown where each person works.'],
        ['icon' => 'lifebuoy', 'title' => 'Support built in', 'text' => 'Raise and follow support tickets without leaving the app.'],
    ];
@endphp

<x-layouts.app title="Kanban boards for teams" class="bg-white">
    <header class="sticky top-0 z-20 border-b border-line bg-white/90 backdrop-blur">
        <nav class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6" aria-label="Main">
            <a href="{{ route('home') }}" class="flex items-center gap-2">
                <x-brand-mark class="size-8" />
                <span class="text-sm font-bold text-ink">{{ config('app.name') }}</span>
            </a>

            <div class="hidden items-center gap-6 text-sm font-medium sm:flex">
                <a href="#features" class="hover:text-ink">Features</a>
                <a href="#plans" class="hover:text-ink">Plans</a>
            </div>

            <div class="flex items-center gap-2">
                <x-button :href="route('login')">Sign in</x-button>
                <x-button :href="route('register')" variant="primary">Get started</x-button>
            </div>
        </nav>
    </header>

    <main>
        {{-- Hero --}}
        <section class="relative overflow-hidden bg-gradient-to-b from-primary/5 to-white">
            <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:py-24">
                <div>
                    <p class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary">
                        <x-icon name="sparkles" class="size-3.5" />
                        Free for one person, one board
                    </p>
                    <h1 class="mt-5 text-4xl font-bold tracking-tight text-ink sm:text-5xl">
                        Plan, track and finish work <span class="text-primary">together</span>.
                    </h1>
                    <p class="mt-5 max-w-xl text-lg">
                        {{ config('app.name') }} gives your team Kanban boards with swimlanes, rich cards, checklists, a calendar and reports, so everyone knows what is next and what is done.
                    </p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        <x-button :href="route('register')" variant="primary" size="lg" class="px-6">Create a free account</x-button>
                        <x-button href="#plans" size="lg" class="px-6">See plans</x-button>
                    </div>
                    <p class="mt-4 text-xs text-ink-subtle">No card needed for the Free plan. Upgrade when you outgrow it.</p>
                </div>

                <div class="relative">
                    <div class="absolute -inset-4 -z-10 rounded-[2rem] bg-primary/10 blur-2xl" aria-hidden="true"></div>
                    <img src="{{ asset('images/landing/hero.jpg') }}" alt="A team lead moving a card across a Kanban board with To do, In progress and Done columns" width="1376" height="768"
                        class="w-full rounded-card border border-line bg-white shadow-xl">
                </div>
            </div>
        </section>

        {{-- Feature highlights --}}
        <section id="features" class="scroll-mt-16 py-16 lg:py-24">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="mx-auto max-w-2xl text-center">
                    <p class="text-sm font-semibold text-primary">Features</p>
                    <h2 class="mt-2 text-3xl font-bold tracking-tight text-ink">Everything your team needs to move work forward</h2>
                    <p class="mt-4">From the first idea to the finished task, in one place your whole team can see.</p>
                </div>

                <div class="mt-16 flex flex-col gap-20">
                    @foreach ($highlights as $highlight)
                        <div class="grid items-center gap-10 lg:grid-cols-2">
                            <div @class(['lg:order-2' => $loop->odd])>
                                <p class="text-sm font-semibold text-primary">{{ $highlight['eyebrow'] }}</p>
                                <h3 class="mt-2 text-2xl font-bold text-ink">{{ $highlight['title'] }}</h3>
                                <p class="mt-4">{{ $highlight['text'] }}</p>
                                <ul class="mt-6 flex flex-col gap-2 text-sm">
                                    @foreach ($highlight['points'] as $point)
                                        <li class="flex items-start gap-2"><x-icon name="check-circle" class="mt-0.5 size-4 shrink-0 text-primary" />{{ $point }}</li>
                                    @endforeach
                                </ul>
                            </div>
                            <img src="{{ asset('images/landing/'.$highlight['image']) }}" alt="{{ $highlight['title'] }}" width="{{ $highlight['width'] }}" height="{{ $highlight['height'] }}" loading="lazy"
                                class="w-full rounded-card border border-line bg-white shadow-sm">
                        </div>
                    @endforeach
                </div>

                <div class="mt-24 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($features as $feature)
                        <div class="rounded-card border border-line p-6">
                            <span class="flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                <x-icon :name="$feature['icon']" class="size-5" />
                            </span>
                            <h3 class="mt-4 font-semibold text-ink">{{ $feature['title'] }}</h3>
                            <p class="mt-1 text-sm">{{ $feature['text'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Plans, live from the plans table (ADR-33) --}}
        <section id="plans" class="scroll-mt-16 bg-surface-muted py-16 lg:py-24">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="mx-auto max-w-2xl text-center">
                    <p class="text-sm font-semibold text-primary">Plans</p>
                    <h2 class="mt-2 text-3xl font-bold tracking-tight text-ink">Start free. Grow when you are ready.</h2>
                    <p class="mt-4">Every account starts on Free. Change plan at any time; moving to a smaller plan never deletes anything.</p>
                </div>

                <div class="mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
                    @foreach ($plans as $plan)
                        <section @class([
                            'flex flex-col gap-6 rounded-card border bg-white p-6',
                            'border-primary ring-2 ring-primary/20' => $plan->chargesPerMember(),
                            'border-line' => ! $plan->chargesPerMember(),
                        ]) data-plan="{{ $plan->code }}">
                            <div>
                                <h3 class="flex items-center justify-between gap-2 text-lg font-semibold text-ink">
                                    {{ $plan->name }}
                                    @if ($plan->chargesPerMember())
                                        <x-chip tone="primary">For teams</x-chip>
                                    @endif
                                </h3>

                                <div class="mt-3 min-h-16">
                                    @if ($plan->isFree())
                                        <p class="text-3xl font-bold text-ink">Free</p>
                                        <p class="text-xs">For as long as you like</p>
                                    @elseif ($plan->price_monthly_cents > 0)
                                        <p class="text-3xl font-bold text-ink">
                                            {{ App\Models\Plan::formatCents($plan->price_monthly_cents, $plan->currency) }}<span class="text-sm font-medium text-ink-muted"> / month</span>
                                        </p>
                                        <p class="text-xs">
                                            @if ($plan->price_yearly_cents > 0)
                                                or {{ App\Models\Plan::formatCents($plan->price_yearly_cents, $plan->currency) }} a year
                                            @endif
                                            @if ($plan->chargesPerMember() && $plan->price_per_member_monthly_cents > 0)
                                                <br>+ {{ App\Models\Plan::formatCents($plan->price_per_member_monthly_cents, $plan->currency) }} a month per extra member
                                            @endif
                                            @unless ($plan->prices_include_vat)
                                                <br><span class="text-ink-subtle">Excluding VAT</span>
                                            @endunless
                                        </p>
                                    @else
                                        <p class="text-xl font-semibold text-ink">Pricing coming soon</p>
                                    @endif
                                </div>
                            </div>

                            <ul class="flex grow flex-col gap-2 text-sm">
                                @foreach ($plan->featureList() as $feature)
                                    <li class="flex items-start gap-2"><x-icon name="check-circle" class="mt-0.5 size-4 shrink-0 text-primary" />{{ $feature }}</li>
                                @endforeach
                            </ul>

                            @if ($plan->is_active)
                                <x-button :href="route('register')" :variant="$plan->chargesPerMember() ? 'primary' : 'outline'" size="lg" class="w-full">
                                    {{ $plan->isFree() ? 'Start for free' : 'Get started' }}
                                </x-button>
                            @else
                                <p class="flex h-10 items-center justify-center rounded-lg bg-surface-muted text-sm font-medium text-ink-subtle">Coming soon</p>
                            @endif
                        </section>
                    @endforeach
                </div>

                <p class="mt-6 text-center text-xs">Paid plans are billed monthly or yearly through PayFast. Prices are in South African rand.</p>
            </div>
        </section>

        {{-- Closing call to action --}}
        <section class="py-16 lg:py-24">
            <div class="mx-auto max-w-4xl px-4 sm:px-6">
                <div class="rounded-[2rem] bg-primary px-6 py-12 text-center text-white sm:px-12">
                    <h2 class="text-3xl font-bold tracking-tight">Ready to get your team organised?</h2>
                    <p class="mx-auto mt-4 max-w-xl text-white/80">Create your free account in a minute, set up your first board and invite your team when you're ready.</p>
                    <div class="mt-8 flex flex-wrap justify-center gap-3">
                        <a href="{{ route('register') }}" class="inline-flex h-10 items-center rounded-lg bg-white px-6 text-sm font-semibold text-primary transition-colors hover:bg-white/90">Create a free account</a>
                        <a href="{{ route('login') }}" class="inline-flex h-10 items-center rounded-lg border border-white/40 px-6 text-sm font-semibold text-white transition-colors hover:bg-white/10">Sign in</a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-line">
        <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-4 py-8 text-xs sm:flex-row sm:px-6">
            <div class="flex items-center gap-2">
                <x-brand-mark class="size-6" />
                <span>&copy; {{ now()->year }} {{ config('app.name') }}</span>
            </div>
            <div class="flex gap-6">
                <a href="#features" class="hover:text-ink">Features</a>
                <a href="#plans" class="hover:text-ink">Plans</a>
                <a href="{{ route('login') }}" class="hover:text-ink">Sign in</a>
                <a href="{{ route('register') }}" class="hover:text-ink">Create account</a>
            </div>
        </div>
    </footer>
</x-layouts.app>
