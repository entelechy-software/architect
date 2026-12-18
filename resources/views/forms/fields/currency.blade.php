@php /** @var \Entelechy\Architect\Forms\Fields\CurrencyField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div x-data="architectNumericBounds({
        minMessage: @js(__('architect::architect.forms_minimum_value_is_min', ['min' => $field->getMin()])),
        maxMessage: @js(__('architect::architect.forms_maximum_value_is_max', ['max' => $field->getMax()])),
    })">
        <x-architect::field-append :field="$field">
            <x-architect::input-group :invalid="$errors->has('formData.'.$field->getName())">
                <x-slot:prefix><span>{{ $field->getCurrency() }}</span></x-slot:prefix>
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
                @if ($field->getSuffix() !== null)
                    <x-slot:suffix><span id="field-{{ $field->getName() }}-suffix">{{ $field->getSuffix() }}</span></x-slot:suffix>
                @endif
            </x-architect::input-group>
        </x-architect::field-append>
        <span id="field-{{ $field->getName() }}-bounds" class="arch-field__hint" role="status" x-text="message"></span>
    </div>
</x-architect::field-wrapper>
