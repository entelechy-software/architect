@php /** @var \Entelechy\Architect\Forms\Fields\DialKnobField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-dial-knob"
         wire:ignore
         x-data="architectDialKnob({ wireField: @js('formData.'.$field->getName()), min: {{ $field->getMin() }}, max: {{ $field->getMax() }}, label: @js($field->getLabel()) })">
        <div x-ref="dial"></div>
    </div>
</x-architect::field-wrapper>
