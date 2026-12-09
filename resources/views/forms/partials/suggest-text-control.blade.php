@php
    /**
     * @var \Entelechy\Architect\Forms\Fields\SuggestTextField $field
     * @var string|null $controlId     Static input id for top-level fields; null inside repeater rows.
     * @var string      $valueBinding  JavaScript for the initial value: an entanglement or `null` with $rowBinding.
     * @var string|null $rowBinding    x-modelable/x-model attributes binding the control to a repeater row.
     */
@endphp
    <div class="arch-suggest-text"
         x-data="architectSuggestText({
            value: {!! $valueBinding !!},
            suggestions: @js($field->getSuggestions($get)),
            sourceUrl: @js($field->getSourceUrl()),
            minChars: @js($field->getMinChars()),
            limit: @js($field->getLimit()),
            debounce: @js($field->getDebounce()),
            labels: @js([
                'loading' => __('architect::architect.forms_suggestions_loading'),
                'error' => __('architect::architect.forms_suggestions_error'),
                'empty' => __('architect::architect.forms_suggestions_empty'),
                'count' => __('architect::architect.forms_suggestions_count'),
            ]),
         })"
         {!! $rowBinding ?? '' !!} x-id="['suggest']"
         x-on:click.outside="close()">
        <div class="arch-suggest-text__control">
            <input type="text" @if ($controlId) id="{{ $controlId }}" @endif class="arch-input" x-ref="input" autocomplete="off"
                   role="combobox" aria-autocomplete="list" x-bind:aria-controls="$id('suggest')"
                   aria-expanded="false" x-bind:aria-expanded="open && items.length > 0 ? 'true' : 'false'"
                   x-bind:aria-activedescendant="activeIndex >= 0 ? $id('suggest') + '-option-' + activeIndex : null"
                   x-bind:value="value ?? ''"
                   x-on:input="onInput($event.target.value)"
                   x-on:keydown.down.prevent="move(1)"
                   x-on:keydown.up.prevent="move(-1)"
                   x-on:keydown.enter="onEnter($event)"
                   x-on:keydown.escape="onEscape($event)"
                   x-on:keydown.tab="close()"
                   @if ($field->getPlaceholder() !== null) placeholder="{{ $field->getPlaceholder() }}" @endif
                   @if ($field->getMaxLength() !== null) maxlength="{{ $field->getMaxLength() }}" @endif
                   @if ($controlId)
                       @required($field->isRequired())
                       @include('architect::forms.partials.field-accessibility', ['field' => $field])
                   @else
                       aria-label="{{ $field->getLabel() }}"
                       @if ($field->isRequired()) aria-required="true" @endif
                   @endif>
            <button type="button" class="arch-button arch-suggest-text__clear" data-variant="ghost" data-color="secondary"
                    x-show="(value ?? '') !== ''" x-cloak x-on:click="clear()"
                    aria-label="{{ __('architect::architect.forms_clear_field', ['label' => $field->getLabel()]) }}">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <ul x-bind:id="$id('suggest')" class="arch-suggest-text__list" role="listbox"
            aria-label="{{ __('architect::architect.forms_suggestions_for_label', ['label' => $field->getLabel()]) }}"
            x-show="open && items.length > 0" x-cloak wire:ignore>
            <template x-for="(item, index) in items" :key="item.value + ':' + index">
                <li class="arch-suggest-text__option" role="option"
                    x-bind:id="$id('suggest') + '-option-' + index"
                    x-bind:aria-selected="index === activeIndex ? 'true' : 'false'"
                    x-bind:data-active="index === activeIndex ? 'true' : 'false'"
                    x-on:pointerdown.prevent="choose(item)">
                    <span class="arch-suggest-text__label" x-text="item.label"></span>
                    <span class="arch-suggest-text__description" x-show="item.description" x-text="item.description"></span>
                </li>
            </template>
        </ul>
        <span class="arch-suggest-text__status" role="status" aria-live="polite" wire:ignore
              x-bind:data-state="state" x-text="state === 'ready' ? '' : message"></span>
        <span class="arch-sr-only" aria-live="polite" wire:ignore x-text="state === 'ready' ? message : ''"></span>
    </div>
