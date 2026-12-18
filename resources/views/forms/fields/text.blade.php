@php /** @var \Entelechy\Architect\Forms\Fields\TextField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    @if ($field->hasAutocomplete())
        @include('architect::forms.partials.text-autocomplete', ['field' => $field, 'get' => $get])
    @else
    <x-architect::field-suffix :field="$field">
        <input type="{{ $field->getInputType() ?? $field->getClientValidationAttributes()['type'] ?? 'text' }}"
               id="field-{{ $field->getName() }}"
               class="arch-input"
               @include('architect::forms.partials.field-accessibility', ['field' => $field])
               @if ($field->getMask() !== null)
                   x-data="architectInputMask({ wireField: @js('formData.'.$field->getName()), mask: @js($field->getMask()) })"
                   x-on:input="onInput($event)"
               @else
                   wire:model="formData.{{ $field->getName() }}"
               @endif
               @if ($field->getPlaceholder() !== null) placeholder="{{ $field->getPlaceholder() }}" @elseif ($field->getMask() === 'sort_code') placeholder="99-99-99" @elseif ($field->getMask() === 'phone') placeholder="+44 7000 000000" @endif
               @if ($field->getMaxLength()) maxlength="{{ $field->getMaxLength() }}" @endif
               @if ($field->getInputMode() !== null) inputmode="{{ $field->getInputMode() }}" @endif
               @if ($field->getInputType() === 'password') autocomplete="off" @endif
               @if ($field->isRequired()) required @endif
               @if (isset($field->getClientValidationAttributes()['pattern'])) pattern="{{ $field->getClientValidationAttributes()['pattern'] }}" @endif>
    </x-architect::field-suffix>
    @endif

    @if ($field->getShowCharCount() && $field->getMaxLength())
        <div class="arch-field__char-count"
             x-data="architectCharCount({
                 name: @js($field->getName()),
                 maxLength: {{ $field->getMaxLength() }},
                 mode: @js($field->getCharCountMode()),
                 message: @js($field->getCharCountMessage()),
             })"
             x-text="display">0</div>
    @endif
</x-architect::field-wrapper>
