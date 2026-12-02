@php /** @var \Entelechy\Architect\Forms\Fields\Slider $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-slider" x-data="{ value: $wire.entangle(@js('formData.'.$field->getName())) }">
        <input type="range"
               id="field-{{ $field->getName() }}"
               class="arch-slider__input"
               @include('architect::forms.partials.field-accessibility', ['field' => $field, 'includeRequired' => false])
               min="{{ $field->getMin() }}"
               max="{{ $field->getMax() }}"
               step="{{ $field->getStep() }}"
               x-model.number="value">
        <span class="arch-slider__value" x-text="value"></span>
    </div>
</x-architect::field-wrapper>
