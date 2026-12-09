@php
    /**
     * @var \Entelechy\Architect\Forms\Fields\MentionTextField $field
     * @var string|null $controlId     Static control id for top-level fields; null inside repeater rows.
     * @var string      $valueBinding  JavaScript for the initial value: an entanglement or `null` with $rowBinding.
     * @var string|null $rowBinding    x-modelable/x-model attributes binding the control to a repeater row.
     * @var string      $display       Readable text for the stored value, rendered so DOM morphing keeps it.
     */
    $triggers = $field->getClientTriggers();
    $tag = $field->isMultiline() ? 'textarea' : 'input';
@endphp
    <div class="arch-mention-text"
         x-data="architectMentionText({
            value: {!! $valueBinding !!},
            triggers: @js((object) $triggers),
            minChars: @js($field->getMinChars()),
            labels: @js([
                'loading' => __('architect::architect.forms_suggestions_loading'),
                'error' => __('architect::architect.forms_suggestions_error'),
                'empty' => __('architect::architect.forms_suggestions_empty'),
                'count' => __('architect::architect.forms_suggestions_count'),
                'removed' => __('architect::architect.forms_mention_removed'),
            ]),
         })"
         {!! $rowBinding ?? '' !!} x-id="['mention']"
         x-on:click.outside="close()">
        <{{ $tag }} @if ($controlId) id="{{ $controlId }}" @endif class="arch-input" x-ref="input" autocomplete="off" spellcheck="true"
            @if ($field->isMultiline()) rows="{{ $field->getRows() }}" aria-multiline="true" @else type="text" value="{{ $display }}" @endif
            role="combobox" aria-autocomplete="list" x-bind:aria-controls="$id('mention')"
            aria-expanded="false" x-bind:aria-expanded="open && items.length > 0 ? 'true' : 'false'"
            x-bind:aria-activedescendant="activeIndex >= 0 ? $id('mention') + '-option-' + activeIndex : null"
            x-effect="if ($el.value !== text) $el.value = text"
            x-on:beforeinput="beforeInput($el)"
            x-on:input="onInput($el)"
            x-on:keydown="onKeydown($event)"
            x-on:click="detect($el.selectionStart ?? text.length)"
            @if ($field->getMaxLength() !== null) maxlength="{{ $field->getMaxLength() }}" @endif
            @if ($field->getPlaceholder() !== null) placeholder="{{ $field->getPlaceholder() }}" @endif
            @if ($controlId)
                @required($field->isRequired())
                @include('architect::forms.partials.field-accessibility', ['field' => $field, 'extraDescriptionIds' => [$controlId.'-mention-hint']])
            @else
                x-bind:aria-describedby="$id('mention') + '-hint'"
                aria-label="{{ $field->getLabel() }}"
                @if ($field->isRequired()) aria-required="true" @endif
            @endif>{!! $field->isMultiline() ? e($display).'</textarea>' : '' !!}
        <span @if ($controlId) id="{{ $controlId }}-mention-hint" @else x-bind:id="$id('mention') + '-hint'" @endif class="arch-field__hint">{{ __('architect::architect.forms_mention_hint', ['triggers' => implode(' ', array_keys($triggers))]) }}</span>
        <ul x-bind:id="$id('mention')" class="arch-suggest-text__list" role="listbox" wire:ignore
            aria-label="{{ __('architect::architect.forms_mention_suggestions') }}" x-show="open && items.length > 0" x-cloak>
            <template x-for="(item, index) in items" :key="item.value">
                <li class="arch-suggest-text__option" role="option"
                    x-bind:id="$id('mention') + '-option-' + index"
                    x-bind:aria-selected="index === activeIndex ? 'true' : 'false'"
                    x-bind:data-active="index === activeIndex ? 'true' : 'false'"
                    x-on:pointerdown.prevent="choose(item)">
                    <span class="arch-suggest-text__label" x-text="(query?.trigger ?? '') + item.label"></span>
                    <span class="arch-suggest-text__description" x-show="item.description" x-text="item.description"></span>
                </li>
            </template>
        </ul>
        <span class="arch-suggest-text__status" role="status" aria-live="polite" wire:ignore
              x-bind:data-state="state" x-text="state === 'ready' ? '' : message"></span>
        <span class="arch-sr-only" aria-live="polite" wire:ignore x-text="state === 'ready' ? message : announcement"></span>
    </div>
