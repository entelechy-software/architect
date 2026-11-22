@php /** @var \Entelechy\Architect\Forms\Fields\DateRangeField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-date-range" x-data="architectDateRange({
        wireField: @js('formData.' . $field->getName()),
        minDate: @js($field->getMinDate()),
        maxDate: @js($field->getMaxDate()),
    })">
        <input type="text"
               x-ref="start"
               id="field-{{ $field->getName() }}"
               class="arch-input"
               placeholder="{{ __('Start date') }}"
               aria-label="{{ $field->getLabel() }} - {{ __('Start date') }}"
               autocomplete="off" @disabled($field->isDisabled($get))>
        <span class="arch-date-range__separator">&rarr;</span>
        <input type="text"
               id="field-{{ $field->getName() }}-end"
               x-ref="end"
               class="arch-input"
               placeholder="{{ __('End date') }}"
               aria-label="{{ $field->getLabel() }} - {{ __('End date') }}"
               autocomplete="off" @disabled($field->isDisabled($get))>
    </div>
</x-architect::field-wrapper>
