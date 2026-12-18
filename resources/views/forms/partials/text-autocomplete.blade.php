<div class="arch-autocomplete"
     x-data="architectAutocomplete({ wireField: @js('formData.'.$field->getName()), options: @js($field->getAutocompleteOptions($get)) })">
    <x-architect::field-suffix :field="$field">
        <input type="text"
               id="field-{{ $field->getName() }}"
               class="arch-input"
               x-ref="input"
               autocomplete="off"
               role="combobox"
               aria-autocomplete="list"
               aria-controls="field-{{ $field->getName() }}-suggestions"
               aria-expanded="false"
               :aria-expanded="suggestions.length > 0 ? 'true' : 'false'"
               :aria-activedescendant="activeIndex >= 0 ? $el.getAttribute('aria-controls') + '-option-' + activeIndex : null"
               x-on:input="onInput($event.target.value)"
               x-on:keydown.down.prevent="move(1)"
               x-on:keydown.up.prevent="move(-1)"
               x-on:keydown.enter="onEnter($event)"
               x-on:keydown.escape="close()"
               x-on:blur="onBlur()"
               @include('architect::forms.partials.field-accessibility', ['field' => $field])
               @if ($field->getPlaceholder() !== null) placeholder="{{ $field->getPlaceholder() }}" @endif>
    </x-architect::field-suffix>
    <div id="field-{{ $field->getName() }}-suggestions" class="arch-autocomplete__suggestions" role="listbox"
         aria-label="{{ __('architect::architect.forms_suggestions_for_label', ['label' => $field->getLabel()]) }}" x-ref="suggestions" wire:ignore></div>
</div>
