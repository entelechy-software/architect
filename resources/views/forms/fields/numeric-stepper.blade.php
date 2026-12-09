@php
    /** @var \Entelechy\Architect\Forms\Fields\NumericStepperField $field */
    $path = \Illuminate\Support\Js::from('formData.'.$field->getName())->toHtml();
@endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-numeric-stepper">
        <button type="button" class="arch-button" data-variant="ghost" aria-label="{{ __('architect::architect.forms_decrease_label', ['label' => $field->getLabel()]) }}" wire:click="$wire.set({{ $path }}, ($wire.get({{ $path }}) ?? 0) - {{ $field->getStep() }})">&minus;</button>
        <input type="number"
               id="field-{{ $field->getName() }}"
               class="arch-input"
               @include('architect::forms.partials.field-accessibility', ['field' => $field])
               step="{{ $field->getStep() }}"
               @if ($field->getMin() !== null) min="{{ $field->getMin() }}" @endif
               @if ($field->getMax() !== null) max="{{ $field->getMax() }}" @endif
               wire:model="formData.{{ $field->getName() }}">
        <button type="button" class="arch-button" data-variant="ghost" aria-label="{{ __('architect::architect.forms_increase_label', ['label' => $field->getLabel()]) }}" wire:click="$wire.set({{ $path }}, ($wire.get({{ $path }}) ?? 0) + {{ $field->getStep() }})">+</button>
    </div>
</x-architect::field-wrapper>
