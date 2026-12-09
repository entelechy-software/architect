@props([
    'field',
    'group' => false,
])

@php
    $errorKey = 'formData.' . $field->getName();
    $type     = Str::kebab(class_basename($field));
    $popover  = method_exists($field, 'getPopover') ? $field->getPopover() : null;
@endphp

<div class="arch-field"
     data-type="{{ $type }}"
     data-required="{{ $field->isRequired() ? 'true' : 'false' }}"
     @if ($errors->has($errorKey)) data-invalid="true" @endif>
    @if ($popover)<div class="arch-field__label-row">@endif
    @if ($group)
    <span class="arch-field__label" id="field-{{ $field->getName() }}-label">
    @else
    <label class="arch-field__label" for="field-{{ $field->getName() }}">
    @endif
        {{ $field->getLabel() }}
        @if ($field->isRequired())<span class="arch-field__required">*</span>@endif
        @if ($field->getTooltip() !== null)
            <i
                class="fas fa-circle-info ms-1 text-xs text-gray-400 dark:text-gray-500 cursor-help"
                title="{{ $field->getTooltip() }}"
            ></i>
        @endif
    @if ($group)</span>@else</label>@endif
    @if ($popover){{ $popover }}</div>@endif

    <div class="arch-field__control">
        {{ $slot }}
    </div>

    @if ($field->getHint() !== null)
        <div id="field-{{ $field->getName() }}-hint" class="arch-field__hint">{{ $field->getHint() }}</div>
    @endif

    @error($errorKey)
        <div id="field-{{ $field->getName() }}-error" class="arch-field__error" role="alert">{{ $message }}</div>
    @enderror
</div>
