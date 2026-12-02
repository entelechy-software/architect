@php
/**
 * @var \Entelechy\Architect\Forms\Fields\ToggleButtons $field
 * @var \Closure(string): mixed $get
 */
@endphp
<x-architect::field-wrapper :field="$field" :group="true">
    <div class="arch-toggle-buttons" role="group" aria-labelledby="field-{{ $field->getName() }}-label"
         @include('architect::forms.partials.field-accessibility', ['field' => $field, 'includeRequired' => false]) x-data="{
            multi: {{ $field->isMultiple() ? 'true' : 'false' }},
            value: $wire.entangle(@js('formData.'.$field->getName())),
            isActive(v) { return this.multi ? (this.value ?? []).includes(v) : this.value === v; },
            toggle(v) {
                if (this.multi) {
                    const arr = this.value ?? [];
                    this.value = arr.includes(v) ? arr.filter(x => x !== v) : [...arr, v];
                } else {
                    this.value = v;
                }
            },
        }">
        @foreach ($field->getOptions($get) as $value => $optionLabel)
            <button type="button"
                    class="arch-toggle-buttons__item"
                    :data-active="isActive(@js((string) $value))"
                    :aria-pressed="isActive(@js((string) $value)) ? 'true' : 'false'"
                    @click="toggle(@js((string) $value))">
                {{ $optionLabel }}
            </button>
        @endforeach
    </div>
</x-architect::field-wrapper>
