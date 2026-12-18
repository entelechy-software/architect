@php
/**
 * @var \Entelechy\Architect\Forms\Fields\SelectField $field
 * @var \Closure(string): mixed $get
 */
@endphp
<x-architect::field-wrapper :field="$field">
    <x-architect::field-suffix :field="$field">
        <select id="field-{{ $field->getName() }}"
                class="arch-select"
                @include('architect::forms.partials.field-accessibility', ['field' => $field])
                wire:model.live="formData.{{ $field->getName() }}">
            <option value="">{{ $field->getPlaceholder() ?? __('architect::architect.forms_select_placeholder') }}</option>
            @foreach ($field->getOptions($get) as $value => $optionLabel)
                <option value="{{ $value }}">{{ $optionLabel }}</option>
            @endforeach
        </select>
    </x-architect::field-suffix>
</x-architect::field-wrapper>
