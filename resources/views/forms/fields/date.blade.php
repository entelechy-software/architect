@php /** @var \Entelechy\Architect\Forms\Fields\DateField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div x-data="{
            init() {
                flatpickr(this.$refs.dateInput, {
                    ...window.architectDatePickerDialogOptions?.(this.$refs.dateInput),
                    ...((locale) => locale === null ? {} : { locale })(@js(\Entelechy\Architect\Support\DatePickerLocale::current())),
                    dateFormat: 'd/m/Y',
                    allowInput: true,
                    onChange: (selectedDates, dateStr) => $wire.set(@js('formData.'.$field->getName()), dateStr),
                });
            },
        }">
        <x-architect::field-suffix :field="$field">
            <input x-ref="dateInput"
                   type="text"
                   id="field-{{ $field->getName() }}"
                   class="arch-input"
                   @include('architect::forms.partials.field-accessibility', ['field' => $field])
                   autocomplete="off"
                   placeholder="{{ $field->getPlaceholder() ?? 'dd/mm/yyyy' }}"
                   value="{{ $field->getDefault() }}">
        </x-architect::field-suffix>
    </div>
</x-architect::field-wrapper>
