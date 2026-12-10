@php /** @var \Entelechy\Architect\Forms\Fields\RecurrenceBuilderField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-recurrence-builder">
        <select id="field-{{ $field->getName() }}" class="arch-select" aria-label="{{ __('architect::architect.forms_frequency') }}" wire:model="formData.{{ $field->getName() }}.freq">
            @foreach ($field->getFrequencies() as $freq)
                <option value="{{ $freq }}">{{ ucfirst($freq) }}</option>
            @endforeach
        </select>
        <input type="number" class="arch-input" min="1" aria-label="{{ __('architect::architect.forms_interval') }}" placeholder="{{ __('architect::architect.forms_interval') }}" wire:model="formData.{{ $field->getName() }}.interval">
        <input type="text" class="arch-input" aria-label="{{ __('architect::architect.forms_until_optional') }}" placeholder="{{ __('architect::architect.forms_until_optional') }}" wire:model="formData.{{ $field->getName() }}.until">
    </div>
</x-architect::field-wrapper>
