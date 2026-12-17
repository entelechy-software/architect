@php /** @var \Entelechy\Architect\Forms\Fields\TimeSpanField $field */ @endphp
<x-architect::field-wrapper :field="$field" :group="true">
    <div class="arch-range-input" role="group" aria-labelledby="field-{{ $field->getName() }}-label"
         x-data="{ span: $wire.entangle(@js('formData.'.$field->getName())),
             get start() { return this.span?.start ?? '' }, set start(value) { this.span = { start: value, end: this.span?.end ?? '' } },
             get end() { return this.span?.end ?? '' }, set end(value) { this.span = { start: this.span?.start ?? '', end: value } } }">
        @foreach (['start' => __('architect::architect.forms_start'), 'end' => __('architect::architect.forms_end')] as $part => $partLabel)
            @if ($part === 'end')
                <span class="arch-range-input__separator" aria-hidden="true">&rarr;</span>
            @endif
            @include('architect::forms.partials.clock-input', [
                'clockId' => 'field-'.$field->getName().($part === 'end' ? '-end' : ''),
                'clockName' => $field->getName().'['.$part.']', 'clockModel' => $part,
                'clockLabel' => $field->getLabel().' - '.$partLabel,
            ])
        @endforeach
    </div>
    @if ($field->getDisplayFormat() !== 'native')
        <span id="field-{{ $field->getName() }}-clock-format" class="arch-field__hint">{{ __('architect::architect.forms_clock_format_'.$field->getDisplayFormat().($field->hasSeconds() ? '_seconds' : '')) }}</span>
    @endif
    <button type="button" class="arch-button" data-variant="ghost" data-color="secondary"
            aria-label="{{ __('architect::architect.forms_clear_field', ['label' => $field->getLabel()]) }}"
            wire:click="$set(@js('formData.'.$field->getName()), null)" @disabled($field->isDisabled($get))>{{ __('architect::architect.forms_clear') }}</button>
</x-architect::field-wrapper>
