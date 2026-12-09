@php
    /** @var \Entelechy\Architect\Forms\Fields\TreeSelectField $field */
    $id = 'field-'.$field->getName();
    $label = $field->getLabel();
@endphp
<x-architect::field-wrapper :field="$field" :group="true">
    <div class="arch-tree-select"
         x-data="architectTreeSelect({
            value: $wire.entangle(@js('formData.'.$field->getName())),
            tree: @js($field->getTree($get)),
            multiple: @js($field->isMultiple()),
            strategy: @js($field->getSelectionStrategy()),
            selectableBranches: @js($field->areBranchesSelectable()),
            labels: @js([
                'selected' => __('architect::architect.forms_tree_selected'),
                'deselected' => __('architect::architect.forms_tree_deselected'),
                'partial' => __('architect::architect.forms_tree_partial'),
            ]),
         })">
        @if ($field->isSearchable())
            <div wire:ignore>
                <input type="search" class="arch-input arch-tree-select__search" x-model="query" autocomplete="off"
                       aria-label="{{ __('architect::architect.forms_search_label', ['label' => $label]) }}"
                       aria-controls="{{ $id }}">
                <p class="arch-tree-select__message" x-show="query.trim() !== '' && rows.length === 0" x-cloak>{{ __('architect::architect.forms_path_no_results') }}</p>
            </div>
        @endif
        {{-- Livewire updates this element's validation attributes; Alpine owns the rows inside it. --}}
        <div id="{{ $id }}" role="tree" class="arch-tree-select__tree" aria-labelledby="{{ $id }}-label" wire:ignore.children
             @if ($field->isMultiple()) aria-multiselectable="true" @endif
             @include('architect::forms.partials.field-accessibility', ['field' => $field])>
                <template x-for="row in rows" :key="row.node.key">
                    <div role="treeitem" class="arch-tree-select__row"
                         x-bind:data-tree-key="row.node.key"
                         x-bind:tabindex="row.node.key === activeKey ? 0 : -1"
                         x-bind:aria-level="row.level" x-bind:aria-setsize="row.setsize" x-bind:aria-posinset="row.posinset"
                         x-bind:aria-expanded="row.node.children.length > 0 ? String(row.open) : null"
                         x-bind:aria-disabled="row.node.disabled ? 'true' : null"
                         @if ($field->isMultiple())
                             x-bind:aria-checked="checked(row.node)"
                         @else
                             x-bind:aria-selected="canChoose(row.node) ? String(isChosen(row.node)) : null"
                         @endif
                         x-bind:data-selected="isChosen(row.node) ? 'true' : 'false'"
                         x-bind:style="'padding-inline-start: ' + (row.level - 1) * 1.25 + 'rem'"
                         x-on:focus="focusKey = row.node.key"
                         x-on:click="activate(row.node)"
                         x-on:keydown="onKeydown($event, row)">
                        <span class="arch-tree-select__toggle arch-directional-icon" aria-hidden="true"
                              x-on:click.stop="toggleExpanded(row.node)"
                              x-text="row.node.children.length > 0 ? (row.open ? '▾' : '▸') : ''"></span>
                        @if ($field->isMultiple())
                            <span class="arch-tree-select__check" aria-hidden="true"
                                  x-bind:data-state="checked(row.node)"></span>
                        @endif
                        <span class="arch-tree-select__label" x-text="row.node.label"></span>
                    </div>
                </template>
        </div>
        <span class="arch-sr-only" role="status" aria-live="polite" wire:ignore x-text="announcement"></span>
    </div>
</x-architect::field-wrapper>
