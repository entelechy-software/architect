@php
    /** @var \Entelechy\Architect\Forms\Fields\DualListboxField $field */
    $id = 'field-'.$field->getName();
    $panes = [
        'available' => ['label' => $field->getAvailableLabel(), 'move' => __('architect::architect.dual_listbox_add_selected'), 'all' => __('architect::architect.dual_listbox_add_all')],
        'selected' => ['label' => $field->getSelectedLabel(), 'move' => __('architect::architect.dual_listbox_remove_selected'), 'all' => __('architect::architect.dual_listbox_remove_all')],
    ];
@endphp
<x-architect::field-wrapper :field="$field" :group="true">
    <div id="{{ $id }}" class="arch-dual-listbox" role="group" aria-labelledby="{{ $id }}-label"
         @include('architect::forms.partials.field-accessibility', ['field' => $field, 'includeRequired' => false])
         wire:ignore.children
         x-data="architectDualListbox({
            value: $wire.entangle(@js('formData.'.$field->getName())),
            id: @js($id),
            options: @js((object) $field->getOptions($get)),
            descriptions: @js((object) $field->getDescriptions()),
            disabled: @js($field->getDisabledOptions()),
            pageSize: @js($field->getPageSize()),
            labels: @js([
                'summary' => __('architect::architect.dual_listbox_summary'),
                'added' => __('architect::architect.dual_listbox_added'),
                'removed' => __('architect::architect.dual_listbox_removed'),
            ]),
         })">
        @foreach ($panes as $pane => $text)
            <div class="arch-dual-listbox__pane">
                <span class="arch-dual-listbox__heading" id="{{ $id }}-{{ $pane }}-label">{{ $text['label'] }}</span>
                @if ($field->isSearchable())
                    <input type="search" class="arch-input arch-dual-listbox__search" autocomplete="off"
                           aria-label="{{ __('architect::architect.forms_search_label', ['label' => $text['label']]) }}"
                           aria-controls="{{ $id }}-{{ $pane }}"
                           x-bind:value="panes.{{ $pane }}.query" x-on:input="search(@js($pane), $event.target.value)">
                @endif
                <div id="{{ $id }}-{{ $pane }}" class="arch-dual-listbox__list" role="listbox" tabindex="0" aria-multiselectable="true"
                     aria-labelledby="{{ $id }}-{{ $pane }}-label" aria-describedby="{{ $id }}-{{ $pane }}-summary"
                     x-bind:aria-activedescendant="panes.{{ $pane }}.active >= 0 && items(@js($pane))[panes.{{ $pane }}.active] ? optionId(@js($pane), panes.{{ $pane }}.active) : null"
                     x-on:keydown="onKeydown($event, @js($pane))">
                    <template x-for="(option, index) in items(@js($pane))" :key="option.key">
                        <div class="arch-dual-listbox__item" role="option"
                             x-bind:id="optionId(@js($pane), index)"
                             x-bind:data-key="option.key"
                             x-bind:aria-selected="isHighlighted(@js($pane), option.key) ? 'true' : 'false'"
                             x-bind:aria-disabled="option.disabled ? 'true' : null"
                             x-bind:data-highlighted="isHighlighted(@js($pane), option.key) ? 'true' : 'false'"
                             x-bind:data-active="panes.{{ $pane }}.active === index ? 'true' : 'false'"
                             x-on:click="toggleHighlight(@js($pane), option)"
                             x-on:dblclick="transfer(@js($pane), [option.key])">
                            <span class="arch-dual-listbox__label" x-text="option.label"></span>
                            <span class="arch-dual-listbox__description" x-show="option.description" x-text="option.description"></span>
                        </div>
                    </template>
                </div>
                <span id="{{ $id }}-{{ $pane }}-summary" class="arch-dual-listbox__summary" x-text="summary(@js($pane))"></span>
                <button type="button" class="arch-button" data-variant="ghost" data-color="primary" data-size="sm"
                        x-show="hasMore(@js($pane))" x-on:click="showMore(@js($pane))">{{ __('architect::architect.dual_listbox_show_more') }}</button>
                <div class="arch-dual-listbox__actions">
                    <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm"
                            x-bind:disabled="panes.{{ $pane }}.highlighted.length === 0" x-on:click="moveHighlighted(@js($pane))">{{ $text['move'] }}</button>
                    <button type="button" class="arch-button" data-variant="ghost" data-color="primary" data-size="sm"
                            x-bind:disabled="matching(@js($pane)).every((option) => option.disabled)" x-on:click="moveAll(@js($pane))">{{ $text['all'] }}</button>
                </div>
            </div>
        @endforeach
        <span class="arch-sr-only" role="status" aria-live="polite" x-text="announcement"></span>
    </div>
</x-architect::field-wrapper>
