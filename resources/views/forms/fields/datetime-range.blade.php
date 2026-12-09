@php /** @var \Entelechy\Architect\Forms\Fields\DateTimeRangeField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-range-input arch-datetime-range" role="group" aria-label="{{ $field->getLabel() }}" x-data="architectDateRange({ wireField: @js('formData.' . $field->getName()), withTime: true, locale: @js(\Entelechy\Architect\Support\DatePickerLocale::current()) })">
        <input type="text" id="field-{{ $field->getName() }}" x-ref="start" class="arch-input"
               placeholder="{{ __('architect::architect.forms_start') }}" aria-label="{{ $field->getLabel() }} - {{ __('architect::architect.forms_start') }}"
               @include('architect::forms.partials.field-accessibility', ['field' => $field])
               autocomplete="off" @disabled($field->isDisabled($get))>
        <span class="arch-range-input__separator arch-datetime-range__separator" aria-hidden="true">&rarr;</span>
        <input type="text" id="field-{{ $field->getName() }}-end" x-ref="end" class="arch-input"
               placeholder="{{ __('architect::architect.forms_end') }}" aria-label="{{ $field->getLabel() }} - {{ __('architect::architect.forms_end') }}"
               @include('architect::forms.partials.field-accessibility', ['field' => $field])
               autocomplete="off" @disabled($field->isDisabled($get))>
    </div>
</x-architect::field-wrapper>
