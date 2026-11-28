{{-- The first problem with a template's item lines (ADR-19), shown under the Items box. --}}
@php($itemsError = $errors->first('item_lines') ?: $errors->first('item_lines.*'))
@if ($itemsError)
    <p id="items-error" class="text-xs text-danger">{{ $itemsError }}</p>
@endif
