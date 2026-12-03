{{-- Panel for <x-tabs>: same $id and $selected, and the $index of its tab. Only the selected panel (0 unless set) starts visible. --}}
@props(['id', 'index', 'selected' => 0])

<div
    role="tabpanel"
    id="{{ $id }}-panel-{{ $index }}"
    aria-labelledby="{{ $id }}-tab-{{ $index }}"
    tabindex="0"
    @if ($index !== $selected) hidden @endif
    {{ $attributes }}
>
    {{ $slot }}
</div>
