@php /** @var \Entelechy\Architect\Forms\Fields\DurationField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <input type="number"
           id="field-{{ $field->getName() }}"
           class="arch-input"
           @include('architect::forms.partials.field-accessibility', ['field' => $field, 'extraDescriptionIds' => ['field-'.$field->getName().'-unit']])
           min="0"
           @if ($field->getMaxMinutes() !== null) max="{{ $field->getMaxMinutes() }}" @endif
           wire:model="formData.{{ $field->getName() }}">
    <span id="field-{{ $field->getName() }}-unit" class="arch-input-group__suffix">{{ __('architect::architect.forms_minutes') }}</span>
</x-architect::field-wrapper>
