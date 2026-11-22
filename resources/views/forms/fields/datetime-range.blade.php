@php /** @var \Entelechy\Architect\Forms\Fields\DateTimeRangeField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-datetime-range" x-data="architectDateRange({ wireField: @js('formData.' . $field->getName()), withTime: true })">
        <input type="text" id="field-{{ $field->getName() }}" x-ref="start" class="arch-input"
               placeholder="{{ __('Start') }}" aria-label="{{ $field->getLabel() }} - {{ __('Start') }}"
               autocomplete="off" @disabled($field->isDisabled($get))>
        <span class="arch-datetime-range__separator">&rarr;</span>
        <input type="text" id="field-{{ $field->getName() }}-end" x-ref="end" class="arch-input"
               placeholder="{{ __('End') }}" aria-label="{{ $field->getLabel() }} - {{ __('End') }}"
               autocomplete="off" @disabled($field->isDisabled($get))>
    </div>
</x-architect::field-wrapper>
