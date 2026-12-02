@php /** @var \Entelechy\Architect\Forms\Fields\YesNoUnknownField $field */ @endphp
<x-architect::field-wrapper :field="$field" :group="true">
    <div class="arch-yes-no-unknown" role="radiogroup" aria-labelledby="field-{{ $field->getName() }}-label"
         @include('architect::forms.partials.field-accessibility', ['field' => $field])>
        <label>
            <input type="radio" name="formData.{{ $field->getName() }}" value="yes" wire:model="formData.{{ $field->getName() }}">
            <span>{{ $field->getYesLabel() }}</span>
        </label>
        <label>
            <input type="radio" name="formData.{{ $field->getName() }}" value="no" wire:model="formData.{{ $field->getName() }}">
            <span>{{ $field->getNoLabel() }}</span>
        </label>
        <label>
            <input type="radio" name="formData.{{ $field->getName() }}" value="unknown" wire:model="formData.{{ $field->getName() }}">
            <span>{{ $field->getUnknownLabel() }}</span>
        </label>
    </div>
</x-architect::field-wrapper>
