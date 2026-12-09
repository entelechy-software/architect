@php /** @var \Entelechy\Architect\Forms\Fields\CurrencyField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div x-data="architectNumericBounds({
        minMessage: @js(__('architect::architect.forms_minimum_value_is_min', ['min' => $field->getMin()])),
        maxMessage: @js(__('architect::architect.forms_maximum_value_is_max', ['max' => $field->getMax()])),
    })">
        <div class="arch-input-group">
            <span class="arch-input-group__prefix">{{ $field->getCurrency() }}</span>
            <input type="number"
                   id="field-{{ $field->getName() }}"
                   class="arch-input"
                   step="{{ $field->getDecimals() > 0 ? '0.' . str_repeat('0', $field->getDecimals() - 1) . '1' : '1' }}"
                   wire:model="formData.{{ $field->getName() }}"
                   @input.capture="enforce($event.target)"
                   @change.capture="enforce($event.target, true)"
                   @include('architect::forms.partials.field-accessibility', ['field' => $field, 'extraDescriptionIds' => ['field-'.$field->getName().'-bounds']])
                   @if ($field->getPlaceholder() !== null) placeholder="{{ $field->getPlaceholder() }}" @endif
                   @if ($field->getMin() !== null) min="{{ $field->getMin() }}" @endif
                   @if ($field->getMax() !== null) max="{{ $field->getMax() }}" @endif>
        </div>
        <span id="field-{{ $field->getName() }}-bounds" class="arch-field__hint" role="status" x-text="message"></span>
    </div>
</x-architect::field-wrapper>
