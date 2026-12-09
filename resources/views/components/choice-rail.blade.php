@props([
    'label',
    'name',
    'options' => [],
    'value' => null,
    'disabledOptions' => [],
    'disabled' => false,
    'loading' => false,
    'required' => false,
])

@php
    if (! is_string($label) || trim($label) === '' || ! is_string($name) || trim($name) === '') {
        throw new \InvalidArgumentException('A choice rail requires a non-empty label and name.');
    }
    if (! is_array($options) || $options === [] || ! is_array($disabledOptions)) {
        throw new \InvalidArgumentException('A choice rail requires options and an array of disabled option values.');
    }
    foreach ($options as $optionValue => $optionLabel) {
        if (! is_string($optionLabel) || trim($optionLabel) === '') {
            throw new \InvalidArgumentException('Choice rail option labels must be non-empty strings.');
        }
    }
    foreach ($disabledOptions as $disabledValue) {
        if ((! is_string($disabledValue) && ! is_int($disabledValue)) || ! array_key_exists($disabledValue, $options)) {
            throw new \InvalidArgumentException('Disabled choice rail values must match an option.');
        }
    }
    if ($value !== null && ((! is_string($value) && ! is_int($value)) || ! array_key_exists($value, $options))) {
        throw new \InvalidArgumentException('The choice rail value must match an option.');
    }
@endphp

<fieldset {{ $attributes->whereDoesntStartWith('wire:model')->class(['arch-choice-rail']) }}
          @if ($disabled || $loading) disabled @endif>
    <legend class="arch-choice-rail__legend">{{ $label }}</legend>
    <div class="arch-choice-rail__options" @if ($loading) aria-busy="true" @endif>
        @foreach ($options as $optionValue => $optionLabel)
            <label class="arch-choice-rail__option">
                <input type="radio"
                       name="{{ $name }}"
                       value="{{ $optionValue }}"
                       {{ $attributes->whereStartsWith('wire:model') }}
                       @if ($value !== null && (string) $value === (string) $optionValue) checked @endif
                       @if (in_array((string) $optionValue, array_map('strval', $disabledOptions), true)) disabled @endif
                       @if ($required) required @endif>
                <span>{{ $optionLabel }}</span>
            </label>
        @endforeach
    </div>
    @if ($loading)<span class="arch-choice-rail__loading" role="status">{{ __('architect::architect.loading') }}</span>@endif
</fieldset>
