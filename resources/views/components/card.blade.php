{{--
    Outlined dashboard card (ADR-4). With a title it renders a header row (icon, title, optional
    $action slot) and a divider above the body.
--}}
@props(['title' => null, 'icon' => null])

<section {{ $attributes->class('w-full rounded-card border border-line p-3 text-ink-muted') }}>
    @if ($title)
        <header class="flex items-center justify-between gap-2">
            <h2 class="flex min-w-0 items-center gap-2 text-sm">
                @if ($icon)
                    <x-icon :name="$icon" class="size-[18px]" />
                @endif
                <span class="truncate font-medium text-ink">{{ $title }}</span>
            </h2>

            {{ $action ?? '' }}
        </header>

        <hr class="my-4 border-line">
    @endif

    {{ $slot }}
</section>
