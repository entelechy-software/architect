@php /** @var \Entelechy\Architect\Forms\Fields\DateTimePicker $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div x-data="{
            init() {
                flatpickr(this.$refs.input, {
                    ...window.architectDatePickerDialogOptions?.(this.$refs.input),
                    ...((locale) => locale === null ? {} : { locale })(@js(\Entelechy\Architect\Support\DatePickerLocale::current())),
                    enableTime: {{ $field->isWithTime() ? 'true' : 'false' }},
                    dateFormat: @js($field->getFormat()),
                    time_24hr: true,
                    allowInput: true,
                    @if ($field->getMinDate()) minDate: @js($field->getMinDate()), @endif
                    @if ($field->getMaxDate()) maxDate: @js($field->getMaxDate()), @endif
                    onChange: (selectedDates, dateStr) => $wire.set(@js('formData.'.$field->getName()), dateStr),
                });
            },
        }">
        <x-architect::field-suffix :field="$field">
            <input x-ref="input"
                   type="text"
                   id="field-{{ $field->getName() }}"
                   class="arch-input"
                   @include('architect::forms.partials.field-accessibility', ['field' => $field])
                   autocomplete="off"
                   placeholder="{{ $field->getPlaceholder() ?? $field->getFormat() }}"
                   value="{{ $field->getDefault() }}">
        </x-architect::field-suffix>
    </div>
</x-architect::field-wrapper>
