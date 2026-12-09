@php /** @var \Entelechy\Architect\Forms\Fields\TimezoneField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <input id="field-{{ $field->getName() }}" class="arch-input" type="text"
           @include('architect::forms.partials.field-accessibility', ['field' => $field])
           list="field-{{ $field->getName() }}-timezones" placeholder="{{ __('architect::architect.forms_search_timezones') }}"
           wire:model="formData.{{ $field->getName() }}" @disabled($field->isDisabled($get))>
    <datalist id="field-{{ $field->getName() }}-timezones">
        @foreach ($field->getTimezones() as $tz)
            <option value="{{ $tz }}"></option>
        @endforeach
    </datalist>
</x-architect::field-wrapper>
