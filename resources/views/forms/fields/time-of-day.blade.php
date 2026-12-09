@php /** @var \Entelechy\Architect\Forms\Fields\TimeOfDayField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    @if ($field->getDisplayFormat() === 'native')
        @include('architect::forms.partials.clock-input', ['clockId' => 'field-'.$field->getName(), 'clockName' => $field->getName(), 'clockWireModel' => 'formData.'.$field->getName()])
    @else
        <span x-data="{ clock: $wire.entangle(@js('formData.'.$field->getName())) }">
            @include('architect::forms.partials.clock-input', ['clockId' => 'field-'.$field->getName(), 'clockName' => $field->getName(), 'clockModel' => 'clock'])
        </span>
    @endif
    @if ($field->getDisplayFormat() !== 'native')
        <span id="field-{{ $field->getName() }}-clock-format" class="arch-field__hint">{{ __('architect::architect.forms_clock_format_'.$field->getDisplayFormat().($field->hasSeconds() ? '_seconds' : '')) }}</span>
    @endif
    <button type="button" class="arch-button" data-variant="ghost" data-color="secondary"
            aria-label="{{ __('architect::architect.forms_clear_field', ['label' => $field->getLabel()]) }}"
            wire:click="$set(@js('formData.'.$field->getName()), null)" @disabled($field->isDisabled($get))>{{ __('architect::architect.forms_clear') }}</button>
</x-architect::field-wrapper>
