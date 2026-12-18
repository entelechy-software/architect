@php /** @var \Entelechy\Architect\Forms\Fields\DecimalField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div x-data="architectNumericBounds({
        decimals: {{ $field->getDecimals() }},
        precisionMessage: @js(__('architect::architect.forms_use_at_most_places_decimal_places', ['places' => $field->getDecimals()])),
    })">
        <x-architect::field-suffix :field="$field">
            <input type="number"
                   id="field-{{ $field->getName() }}"
                   class="arch-input"
                   step="{{ $field->getStep() }}"
                   wire:model="formData.{{ $field->getName() }}"
                   @input.capture="enforce($event.target)"
                   @change.capture="enforce($event.target, true)"
                   @include('architect::forms.partials.field-accessibility', ['field' => $field, 'extraDescriptionIds' => ['field-'.$field->getName().'-precision']])
                   @if ($field->getPlaceholder() !== null) placeholder="{{ $field->getPlaceholder() }}" @endif>
        </x-architect::field-suffix>
        <span id="field-{{ $field->getName() }}-precision" class="arch-field__hint" role="status" x-text="message"></span>
    </div>
</x-architect::field-wrapper>
