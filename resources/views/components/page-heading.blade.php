{{-- Top-bar heading for inner pages: an icon, the page title and a short subtitle. iconClasses replaces the icon's default outlined circle. --}}
@props(['title', 'subtitle' => null, 'icon' => null, 'iconClasses' => null])

@if ($icon)
    <span class="flex size-10 shrink-0 items-center justify-center rounded-full {{ $iconClasses ?? 'border border-line text-primary' }}">
        <x-icon :name="$icon" class="size-5" />
    </span>
@endif
<div class="min-w-0">
    <h1 class="truncate text-sm font-semibold text-ink">{{ $title }}</h1>
    @if ($subtitle)
        <p class="truncate text-xs font-medium text-ink-muted">{{ $subtitle }}</p>
    @endif
</div>
