@php /** @var \Entelechy\Architect\Forms\Fields\DependencyBuilderField $field */ @endphp
@php $id = 'field-' . $field->getName(); @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-dependency-builder" role="group" aria-label="{{ $field->getLabel() }}">
        <div class="arch-dependency-builder__part">
            <label class="arch-dependency-builder__label" for="{{ $id }}-field">{{ __('architect::architect.forms_field') }}</label>
            <select id="{{ $id }}-field" class="arch-select" wire:model="formData.{{ $field->getName() }}.field">
                @foreach ($field->getAvailableFields() as $f)
                    <option value="{{ $f }}">{{ $f }}</option>
                @endforeach
            </select>
        </div>
        <div class="arch-dependency-builder__part arch-dependency-builder__part--operator">
            <label class="arch-dependency-builder__label" for="{{ $id }}-operator">{{ __('architect::architect.forms_operator') }}</label>
            <select id="{{ $id }}-operator" class="arch-select" wire:model="formData.{{ $field->getName() }}.operator">
                @foreach ($field->getAvailableOperators() as $operator)
                    <option value="{{ $operator }}">{{ str_replace('_', ' ', $operator) }}</option>
                @endforeach
            </select>
        </div>
        <div class="arch-dependency-builder__part">
            <label class="arch-dependency-builder__label" for="{{ $id }}-value">{{ __('architect::architect.forms_value') }}</label>
            <input id="{{ $id }}-value" type="text" class="arch-input" wire:model="formData.{{ $field->getName() }}.value">
        </div>
    </div>
</x-architect::field-wrapper>
