@php
    /** @var \Entelechy\Architect\Forms\Fields\PathChoiceField $field */
    $id = 'field-'.$field->getName();
    $label = $field->getLabel();
@endphp
<x-architect::field-wrapper :field="$field" :group="true">
    <div id="{{ $id }}" class="arch-path-choice" role="group" aria-labelledby="{{ $id }}-label"
         @include('architect::forms.partials.field-accessibility', ['field' => $field, 'includeRequired' => false])
         wire:ignore.children
         x-data="architectPathChoice({
            value: $wire.entangle(@js('formData.'.$field->getName())),
            tree: @js($field->getTree($get)),
            multiple: @js($field->isMultiple()),
            selectableBranches: @js($field->areBranchesSelectable()),
            childrenUrl: @js($field->getChildrenUrl()),
            selectedLabels: @js((object) $field->getSelectedLabels($get($field->getName()), $get)),
            separator: @js($field->getSeparator()),
            labels: @js([
                'loading' => __('architect::architect.forms_path_loading'),
                'loaded' => __('architect::architect.forms_path_loaded'),
                'error' => __('architect::architect.forms_path_error'),
                'chosen' => __('architect::architect.forms_path_chosen'),
                'removed' => __('architect::architect.forms_path_removed'),
            ]),
         })">
        <div class="arch-path-choice__body">
            <div class="arch-path-choice__selected">
                <span class="arch-path-choice__empty" x-show="paths.length === 0">{{ __('architect::architect.forms_path_none') }}</span>
                <ul class="arch-path-choice__chips" x-show="paths.length > 0" x-cloak>
                    <template x-for="path in paths" :key="JSON.stringify(path)">
                        <li class="arch-path-choice__chip">
                            <span x-text="labelFor(path)"></span>
                            <button type="button" class="arch-path-choice__remove"
                                    x-bind:aria-label="@js(__('architect::architect.forms_path_remove', ['path' => '__PATH__'])).replace('__PATH__', labelFor(path))"
                                    x-on:click="remove(path)"><span aria-hidden="true">&times;</span></button>
                        </li>
                    </template>
                </ul>
            </div>

            @if ($field->isSearchable())
                <input type="search" class="arch-input arch-path-choice__search" x-model="query" autocomplete="off"
                       aria-label="{{ __('architect::architect.forms_path_search', ['label' => $label]) }}"
                       aria-controls="{{ $id }}-results">
                <div id="{{ $id }}-results" x-show="query.trim() !== ''" x-cloak>
                    <ul class="arch-path-choice__results" aria-label="{{ __('architect::architect.forms_path_results', ['label' => $label]) }}">
                        <template x-for="result in results" :key="JSON.stringify(result.path)">
                            <li>
                                <button type="button" class="arch-path-choice__result" x-on:click="chooseResult(result)"
                                        x-bind:aria-pressed="isSelected(result.path) ? 'true' : 'false'"
                                        x-text="result.labels.join(@js($field->getSeparator()))"></button>
                            </li>
                        </template>
                    </ul>
                    <p class="arch-path-choice__message" x-show="results.length === 0">{{ __('architect::architect.forms_path_no_results') }}</p>
                </div>
            @endif

            <div class="arch-path-choice__columns">
                <template x-for="column in columns" :key="JSON.stringify(column.parent)">
                    <div class="arch-path-choice__column" role="group"
                         x-bind:aria-label="@js(__('architect::architect.forms_path_level', ['label' => $label, 'level' => '__LEVEL__'])).replace('__LEVEL__', column.level + 1)"
                         x-bind:aria-busy="column.state === 'loading' ? 'true' : 'false'">
                        <p class="arch-path-choice__message" x-show="column.state === 'loading'">{{ __('architect::architect.forms_path_loading') }}</p>
                        <p class="arch-path-choice__message" data-state="error" x-show="column.state === 'error'">
                            {{ __('architect::architect.forms_path_error') }}
                            <button type="button" class="arch-button" data-variant="ghost" data-color="primary" data-size="sm"
                                    x-on:click="retry(column.parent)">{{ __('architect::architect.forms_path_retry') }}</button>
                        </p>
                        <ul class="arch-path-choice__options">
                            <template x-for="(node, index) in column.nodes" :key="node.key">
                                <li class="arch-path-choice__option">
                                    <button type="button" class="arch-path-choice__node"
                                            x-bind:data-path-level="column.level" x-bind:data-path-index="index"
                                            x-bind:disabled="node.disabled"
                                            x-bind:data-active="isActive(column.level, node.key) ? 'true' : 'false'"
                                            x-bind:aria-expanded="isBranch(node) ? String(isActive(column.level, node.key)) : null"
                                            x-bind:aria-pressed="isBranch(node) ? null : String(isSelected([...column.parent, node.key]))"
                                            x-on:click="activate(column.level, node)"
                                            x-on:keydown="onKeydown($event, column.level, index)">
                                        <i class="arch-path-choice__icon" x-show="node.icon" x-bind:class="node.icon" aria-hidden="true"></i>
                                        <span class="arch-path-choice__text">
                                            <span class="arch-path-choice__label" x-text="node.label"></span>
                                            <span class="arch-path-choice__description" x-show="node.description" x-text="node.description"></span>
                                        </span>
                                        <span class="arch-badge" data-size="sm" data-variant="soft" data-color="gray" x-show="node.badge" x-text="node.badge"></span>
                                        <span class="arch-path-choice__chevron arch-directional-icon" x-show="isBranch(node)" aria-hidden="true">&rsaquo;</span>
                                    </button>
                                    <template x-if="isBranch(node) && @js($field->areBranchesSelectable()) && !node.disabled">
                                        <button type="button" class="arch-button arch-path-choice__choose" data-variant="ghost" data-color="primary" data-size="sm"
                                                x-bind:aria-pressed="String(isSelected([...column.parent, node.key]))"
                                                x-bind:aria-label="@js(__('architect::architect.forms_path_choose', ['label' => '__LABEL__'])).replace('__LABEL__', node.label)"
                                                x-on:click="choose([...column.parent, node.key])">&check;</button>
                                    </template>
                                </li>
                            </template>
                        </ul>
                    </div>
                </template>
            </div>
            <span class="arch-sr-only" role="status" aria-live="polite" x-text="announcement"></span>
        </div>
    </div>
</x-architect::field-wrapper>
