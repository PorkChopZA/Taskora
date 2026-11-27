{{--
    Labelled multi-line input with its validation message and an optional hint (ADR-4 tokens).
    A class attribute styles the wrapper; other attributes go on the textarea.
--}}
@props(['name', 'label', 'value' => null, 'hint' => null, 'rows' => 3])

@php
    $id = $attributes->get('id', $name);
    $hasError = $errors->has($name);
    $describedBy = collect([$hint ? $id.'-hint' : null, $hasError ? $id.'-error' : null])->filter()->implode(' ');
@endphp

<div {{ $attributes->only('class')->class('flex flex-col gap-1.5') }}>
    <label for="{{ $id }}" class="text-xs font-medium text-ink">{{ $label }}</label>
    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @if ($hasError) aria-invalid="true" @endif
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->except(['id', 'class'])->class([
            'w-full rounded-lg border bg-white px-2.5 py-1.5 text-sm text-ink outline-none transition-colors placeholder:text-ink-subtle focus:ring-2',
            'border-line focus:border-primary focus:ring-primary/20' => ! $hasError,
            'border-danger focus:border-danger focus:ring-danger/20' => $hasError,
        ]) }}
    >{{ old($name, $value) }}</textarea>
    @if ($hint)
        <p id="{{ $id }}-hint" class="text-xs">{{ $hint }}</p>
    @endif
    @if ($hasError)
        <p id="{{ $id }}-error" class="text-xs text-danger">{{ $errors->first($name) }}</p>
    @endif
</div>
