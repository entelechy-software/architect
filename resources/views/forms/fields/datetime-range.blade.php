@php /** @var \Entelechy\Architect\Forms\Fields\DateTimeRangeField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-range-input arch-datetime-range" role="group" aria-label="{{ $field->getLabel() }}" x-data="architectDateRange({ wireField: @js('formData.' . $field->getName()), withTime: true })">
        <input type="text" id="field-{{ $field->getName() }}" x-ref="start" class="arch-input"
               placeholder="{{ __('Start') }}" aria-label="{{ $field->getLabel() }} - {{ __('Start') }}"
               @if ($errors->has('formData.' . $field->getName())) aria-invalid="true" aria-describedby="field-{{ $field->getName() }}-error" @endif
               autocomplete="off" @disabled($field->isDisabled($get))>
        <span class="arch-range-input__separator arch-datetime-range__separator" aria-hidden="true">&rarr;</span>
        <input type="text" id="field-{{ $field->getName() }}-end" x-ref="end" class="arch-input"
               placeholder="{{ __('End') }}" aria-label="{{ $field->getLabel() }} - {{ __('End') }}"
               @if ($errors->has('formData.' . $field->getName())) aria-invalid="true" aria-describedby="field-{{ $field->getName() }}-error" @endif
               autocomplete="off" @disabled($field->isDisabled($get))>
    </div>
</x-architect::field-wrapper>
