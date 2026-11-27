{{--
    Labelled multi-line input with its validation message and an optional hint (ADR-4 tokens).
    Pass bag to name the error bag of the form this field belongs to. A class attribute styles the wrapper; other attributes go on the textarea.
--}}
@props(['name', 'label', 'value' => null, 'hint' => null, 'rows' => 3, 'bag' => 'default'])

@php
    $id = $attributes->get('id', $name);
    // Old input is reused only when this field's own form failed: a page with two forms that both have a
    // "name" field must not copy one form's rejected input into the other (REL-19).
    $bagErrors = $errors->getBag($bag);
    $hasError = $bagErrors->has($name);
    $shownValue = $bagErrors->any() ? old($name, $value) : $value;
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
    >{{ $shownValue }}</textarea>
    @if ($hint)
        <p id="{{ $id }}-hint" class="text-xs">{{ $hint }}</p>
    @endif
    @if ($hasError)
        <p id="{{ $id }}-error" class="text-xs text-danger">{{ $bagErrors->first($name) }}</p>
    @endif
</div>
