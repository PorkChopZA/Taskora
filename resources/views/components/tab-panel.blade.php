{{-- Panel for <x-tabs>: same $id, and the $index of its tab. Only the first panel starts visible. --}}
@props(['id', 'index'])

<div
    role="tabpanel"
    id="{{ $id }}-panel-{{ $index }}"
    aria-labelledby="{{ $id }}-tab-{{ $index }}"
    tabindex="0"
    @if ($index !== 0) hidden @endif
    {{ $attributes }}
>
    {{ $slot }}
</div>
