@php /** @var \Entelechy\Architect\Forms\Fields\DateRangeField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-range-input arch-date-range" role="group" aria-label="{{ $field->getLabel() }}" x-data="architectDateRange({
        wireField: @js('formData.' . $field->getName()),
        minDate: @js($field->getMinDate()),
        maxDate: @js($field->getMaxDate()),
        locale: @js(\Entelechy\Architect\Support\DatePickerLocale::current()),
    })">
        <input type="text"
               x-ref="start"
               id="field-{{ $field->getName() }}"
               class="arch-input"
               placeholder="{{ __('architect::architect.forms_start_date') }}"
               aria-label="{{ $field->getLabel() }} - {{ __('architect::architect.forms_start_date') }}"
               @include('architect::forms.partials.field-accessibility', ['field' => $field])
               autocomplete="off" @disabled($field->isDisabled($get))>
        <span class="arch-range-input__separator arch-date-range__separator" aria-hidden="true">&rarr;</span>
        <input type="text"
               id="field-{{ $field->getName() }}-end"
               x-ref="end"
               class="arch-input"
               placeholder="{{ __('architect::architect.forms_end_date') }}"
               aria-label="{{ $field->getLabel() }} - {{ __('architect::architect.forms_end_date') }}"
               @include('architect::forms.partials.field-accessibility', ['field' => $field])
               autocomplete="off" @disabled($field->isDisabled($get))>
    </div>
</x-architect::field-wrapper>
