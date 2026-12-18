@php /** @var \Entelechy\Architect\Forms\Fields\DateTimeField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div x-data="{
            init() {
                flatpickr(this.$refs.dateTimeInput, {
                    ...window.architectDatePickerDialogOptions?.(this.$refs.dateTimeInput),
                    ...((locale) => locale === null ? {} : { locale })(@js(\Entelechy\Architect\Support\DatePickerLocale::current())),
                    enableTime: true,
                    dateFormat: 'd/m/Y H:i',
                    time_24hr: true,
                    allowInput: true,
                    onChange: (selectedDates, dateStr) => $wire.set(@js('formData.'.$field->getName()), dateStr),
                });
            },
        }">
        <x-architect::field-suffix :field="$field">
            <input x-ref="dateTimeInput"
                   type="text"
                   id="field-{{ $field->getName() }}"
                   class="arch-input"
                   @include('architect::forms.partials.field-accessibility', ['field' => $field])
                   autocomplete="off"
                   placeholder="{{ $field->getPlaceholder() ?? 'dd/mm/yyyy hh:mm' }}"
                   value="{{ $field->getDefault() }}">
        </x-architect::field-suffix>
    </div>
</x-architect::field-wrapper>
