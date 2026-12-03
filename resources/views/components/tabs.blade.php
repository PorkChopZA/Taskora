{{--
    Segmented tab control (ADR-4). $tabs: list of labels. Pair each tab with an <x-tab-panel> that
    uses the same $id and its index, and the same $selected (the tab shown first; 0 unless set).
    resources/js/app.js switches panels; without JS the selected panel stays visible.
--}}
@props(['id', 'tabs' => [], 'label' => null, 'selected' => 0])

<div
    role="tablist"
    data-tabs
    @if ($label) aria-label="{{ $label }}" @endif
    {{ $attributes->class('flex rounded-lg bg-surface-muted p-1 text-xs font-medium') }}
>
    @foreach ($tabs as $index => $tab)
        <button
            type="button"
            role="tab"
            id="{{ $id }}-tab-{{ $index }}"
            aria-controls="{{ $id }}-panel-{{ $index }}"
            aria-selected="{{ $index === $selected ? 'true' : 'false' }}"
            tabindex="{{ $index === $selected ? '0' : '-1' }}"
            class="w-full rounded-lg border border-transparent px-2 py-1.5 transition-colors duration-200 hover:text-ink aria-selected:border-line aria-selected:bg-white aria-selected:text-ink"
        >
            {{ $tab }}
        </button>
    @endforeach
</div>
