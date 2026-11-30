{{-- Top-bar heading for inner pages: an icon, the page title and a short subtitle. iconClasses replaces the icon's default outlined circle. On phones the icon sits at the right end of the bar, with the menu button on the left (layouts.dashboard). --}}
@props(['title', 'subtitle' => null, 'icon' => null, 'iconClasses' => null])

@if ($icon)
    <span class="order-last ms-auto flex size-10 shrink-0 items-center justify-center rounded-full md:order-none md:ms-0 {{ $iconClasses ?? 'border border-line text-primary' }}">
        <x-icon :name="$icon" class="size-5" />
    </span>
@endif
<div class="min-w-0">
    <h1 class="truncate text-sm font-semibold text-ink">{{ $title }}</h1>
    @if ($subtitle)
        <p class="truncate text-xs font-medium text-ink-muted">{{ $subtitle }}</p>
    @endif
</div>
