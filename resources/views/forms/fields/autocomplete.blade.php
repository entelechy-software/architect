@php /** @var \Entelechy\Architect\Forms\Fields\AutocompleteField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-autocomplete"
         wire:ignore
         x-data="architectAutocomplete({
            wireField: 'formData.{{ $field->getName() }}',
            options: @js($field->getOptions(fn (string $f) => null)),
         })">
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
               @if ($field->getPlaceholder() !== null) placeholder="{{ $field->getPlaceholder() }}" @endif>
        <div class="arch-autocomplete__suggestions" x-ref="suggestions"></div>
    </div>
</x-architect::field-wrapper>
