@php /** @var \Entelechy\Architect\Forms\Fields\TextField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    @if ($field->hasAutocomplete())
        <div class="arch-autocomplete"
             wire:ignore
             x-data="architectAutocomplete({ wireField: @js('formData.'.$field->getName()), options: @js($field->getAutocompleteOptions($get)) })">
            <input type="text"
                   id="field-{{ $field->getName() }}"
                   class="arch-input"
                   x-ref="input"
                   autocomplete="off"
                   x-on:input="onInput($event.target.value)"
                   x-on:keydown.down.prevent="move(1)"
                   x-on:keydown.up.prevent="move(-1)"
                   x-on:keydown.enter.prevent="chooseActive()"
                   x-on:keydown.escape="close()"
                   x-on:blur="close()"
                   @include('architect::forms.partials.field-accessibility', ['field' => $field])
                   @php if ($field->isRequired()) echo ' aria-required="true"'; @endphp
                   @if ($field->getPlaceholder() !== null) placeholder="{{ $field->getPlaceholder() }}" @endif>
            <div class="arch-autocomplete__suggestions" x-ref="suggestions"></div>
        </div>
    @else
    <input type="{{ $field->getClientValidationAttributes()['type'] ?? 'text' }}"
           id="field-{{ $field->getName() }}"
           class="arch-input"
           @include('architect::forms.partials.field-accessibility', ['field' => $field])
           @if ($field->getMask() !== null)
               wire:ignore
               x-data="architectInputMask({ wireField: @js('formData.'.$field->getName()), mask: @js($field->getMask()) })"
               x-on:input="onInput($event)"
           @else
               wire:model="formData.{{ $field->getName() }}"
           @endif
           @if ($field->getPlaceholder() !== null) placeholder="{{ $field->getPlaceholder() }}" @elseif ($field->getMask() === 'sort_code') placeholder="99-99-99" @elseif ($field->getMask() === 'phone') placeholder="+44 7000 000000" @endif
           @if ($field->getMaxLength()) maxlength="{{ $field->getMaxLength() }}" @endif
           @if ($field->isRequired()) required @endif
           @if (isset($field->getClientValidationAttributes()['pattern'])) pattern="{{ $field->getClientValidationAttributes()['pattern'] }}" @endif>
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
