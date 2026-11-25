@php
    /**
     * One sub-field inside a Repeater / Builder / BlockEditor row, bound to the Alpine `row` object.
     * Picks a control matching the sub-field's type so row values keep the type its rules expect
     * (numbers stay numbers, checkboxes stay booleans, selects only offer declared options).
     *
     * @var object $subField
     */
    use Entelechy\Architect\Forms\Fields;

    $name     = method_exists($subField, 'getName') ? $subField->getName() : '';
    $label    = method_exists($subField, 'getLabel') ? $subField->getLabel() : '';
    $model    = 'row[' . Illuminate\Support\Js::from($name)->toHtml() . ']';
    $required = method_exists($subField, 'isRequired') && $subField->isRequired();
    $maxLen   = method_exists($subField, 'getMaxLength') ? $subField->getMaxLength() : null;
    $hint     = method_exists($subField, 'getPlaceholder') ? $subField->getPlaceholder() : null;

    $isBoolean = $subField instanceof Fields\CheckboxField || $subField instanceof Fields\Toggle;
    $isNumber  = $subField instanceof Fields\IntegerField
        || $subField instanceof Fields\DecimalField
        || $subField instanceof Fields\CurrencyField
        || $subField instanceof Fields\PercentageField
        || $subField instanceof Fields\NumericStepperField
        || $subField instanceof Fields\Slider;
    $isSelect  = ($subField instanceof Fields\SelectField || $subField instanceof Fields\Radio
        || $subField instanceof Fields\ButtonGroupField || $subField instanceof Fields\SegmentedControlField)
        && method_exists($subField, 'getOptions');

    $numberAttrs = [];
    if ($isNumber) {
        $step = method_exists($subField, 'getStep') ? $subField->getStep() : null;
        $numberAttrs = [
            'min'  => method_exists($subField, 'getMin') ? $subField->getMin() : null,
            'max'  => method_exists($subField, 'getMax') ? $subField->getMax() : null,
            'step' => $step ?? ($subField instanceof Fields\IntegerField ? 1 : 'any'),
        ];
    }
@endphp
@if ($isBoolean)
    <label class="arch-checkbox">
        <input type="checkbox" class="arch-checkbox__input" x-model="{{ $model }}">
        <span class="arch-field__label">{{ $label }}</span>
    </label>
@else
    <label class="arch-repeater__sub-field">
        <span class="arch-field__label">{{ $label }}@if ($required)<span class="arch-field__required">*</span>@endif</span>
        @if ($isSelect)
            <select class="arch-input" x-model="{{ $model }}" @if ($required) aria-required="true" @endif>
                <option value="">{{ __('— Select —') }}</option>
                @foreach ($subField->getOptions(fn (string $f): mixed => null) as $optionValue => $optionLabel)
                    <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
                @endforeach
            </select>
        @elseif ($subField instanceof Fields\TextareaField)
            <textarea class="arch-textarea" rows="{{ $subField->getRows() }}" x-model="{{ $model }}"
                      @if ($maxLen) maxlength="{{ $maxLen }}" @endif
                      @if ($hint !== null) placeholder="{{ $hint }}" @endif
                      @if ($required) aria-required="true" @endif></textarea>
        @elseif ($isNumber)
            <input type="number" inputmode="decimal" class="arch-input" x-model.number="{{ $model }}"
                   @foreach ($numberAttrs as $attr => $value) @if ($value !== null) {{ $attr }}="{{ $value }}" @endif @endforeach
                   @if ($hint !== null) placeholder="{{ $hint }}" @endif
                   @if ($required) aria-required="true" @endif>
        @else
            <input type="text" class="arch-input" x-model="{{ $model }}"
                   @if ($maxLen) maxlength="{{ $maxLen }}" @endif
                   @if ($hint !== null) placeholder="{{ $hint }}" @endif
                   @if ($required) aria-required="true" @endif>
        @endif
    </label>
@endif
