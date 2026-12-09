@php /** @var \Entelechy\Architect\Forms\Fields\NaturalLanguageDateField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <input type="text"
           id="field-{{ $field->getName() }}"
           class="arch-input"
           @include('architect::forms.partials.field-accessibility', ['field' => $field])
           wire:model="formData.{{ $field->getName() }}"
           @if ($field->getPlaceholder() !== null) placeholder="{{ $field->getPlaceholder() }}" @else placeholder="{{ __('architect::architect.forms_e_g_next_friday_at_2pm') }}" @endif>
    {{-- Host app's parser populates this preview; kept visible/correctable per the reference document's guidance. --}}
    <p class="arch-field__preview" data-parsed-preview="formData.{{ $field->getName() }}"></p>
</x-architect::field-wrapper>
