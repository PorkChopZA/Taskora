{{--
    A rich-text field (ADR-15). Without JavaScript it is a plain textarea of the HTML; resources/js/rich-text.js
    hides the textarea and mounts a Tiptap editor with a toolbar, keeping the textarea in step so the form
    posts as usual. The server cleans whatever arrives (App\Casts\SanitizedHtml).
--}}
@props(['name', 'label', 'value' => null, 'bag' => 'default'])

@php
    $id = $attributes->get('id', $name);
    $bagErrors = $errors->getBag($bag);
    $hasError = $bagErrors->has($name);
    $shownValue = $bagErrors->any() ? old($name, $value) : $value;
    $tools = [
        ['bold', 'Bold', '<strong>B</strong>'],
        ['italic', 'Italic', '<em>I</em>'],
        ['strike', 'Strikethrough', '<s>S</s>'],
        ['heading', 'Heading', 'H'],
        ['bulletList', 'Bulleted list', '•'],
        ['orderedList', 'Numbered list', '1.'],
        ['blockquote', 'Quote', '“'],
        ['code', 'Code', '&lt;/&gt;'],
        ['link', 'Link', '🔗'],
    ];
@endphp

<div {{ $attributes->only('class')->class('flex flex-col gap-1.5') }} data-rich-text>
    <label for="{{ $id }}" class="text-xs font-medium text-ink" data-rich-text-label>{{ $label }}</label>

    <div hidden class="overflow-hidden rounded-lg border border-line bg-white focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/20" data-rich-text-frame>
        <div role="toolbar" aria-label="{{ $label }} formatting" class="flex flex-wrap gap-0.5 border-b border-line bg-surface-muted/60 px-1.5 py-1">
            @foreach ($tools as [$command, $title, $icon])
                <button type="button" data-rich-text-command="{{ $command }}" aria-pressed="false" title="{{ $title }}"
                    class="flex h-7 min-w-7 items-center justify-center rounded px-1.5 text-xs text-ink-muted hover:bg-white hover:text-ink aria-pressed:bg-white aria-pressed:text-primary aria-pressed:shadow-xs">
                    <span aria-hidden="true">{!! $icon !!}</span>
                    <span class="sr-only">{{ $title }}</span>
                </button>
            @endforeach
        </div>
        <div class="rich-text min-h-36 px-3 py-2 text-sm text-ink" data-rich-text-editor aria-label="{{ $label }}"></div>
    </div>

    <textarea id="{{ $id }}" name="{{ $name }}" rows="6" maxlength="{{ App\Casts\SanitizedHtml::MAX_LENGTH }}" data-rich-text-input
        @class([
            'w-full rounded-lg border bg-white px-2.5 py-1.5 text-sm text-ink outline-none focus:ring-2',
            'border-line focus:border-primary focus:ring-primary/20' => ! $hasError,
            'border-danger focus:border-danger focus:ring-danger/20' => $hasError,
        ])>{{ $shownValue }}</textarea>

    @if ($hasError)
        <p class="text-xs text-danger">{{ $bagErrors->first($name) }}</p>
    @endif
</div>
