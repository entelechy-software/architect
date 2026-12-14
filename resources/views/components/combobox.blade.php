@props(['label', 'name', 'options' => [], 'value' => null, 'multiple' => false, 'allowCustom' => false, 'placeholder' => null, 'id' => null, 'disabled' => false, 'source' => null, 'param' => 'q', 'minChars' => 1, 'debounce' => 250])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A combobox requires a non-empty accessible label.');
    }
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A combobox requires a field name of letters, digits, dots, hyphens and underscores, starting with a letter.');
    }
    foreach (['multiple' => $multiple, 'allowCustom' => $allowCustom, 'disabled' => $disabled] as $__option => $__flag) {
        if (! is_bool($__flag)) {
            throw new \InvalidArgumentException("A combobox {$__option} option must be true or false.");
        }
    }
    if ($id !== null && (! is_string($id) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $id) !== 1)) {
        throw new \InvalidArgumentException('A combobox id must be letters, digits, hyphens and underscores, starting with a letter.');
    }
    $__remote = \Entelechy\Architect\Elemental\ChoiceItems::remote($source, $param, $minChars, $debounce);
    $__items = \Entelechy\Architect\Elemental\ChoiceItems::normalise($options, $__remote !== null);
    $__values = array_column($__items, 'value');
    if ($multiple) {
        $value ??= [];
        if (! is_array($value) || ! array_is_list($value) || (! $allowCustom && $__remote === null && array_diff($value, $__values) !== [])) {
            throw new \InvalidArgumentException('A multiple combobox value must be a list of its option values.');
        }
    } elseif ($value !== null && (! is_string($value) || (! $allowCustom && $__remote === null && ! in_array($value, $__values, true)))) {
        throw new \InvalidArgumentException('A combobox value must be one of its option values or null.');
    }
    $__options = [
        'name' => $name, 'items' => $__items, 'value' => $value, 'multiple' => $multiple, 'allowCustom' => $allowCustom,
        ...($__remote ?? []),
        'labels' => [
            'empty' => __('architect::architect.command_menu_empty'), 'result' => __('architect::architect.command_menu_result'), 'results' => __('architect::architect.command_menu_results'),
            'loading' => __('architect::architect.command_menu_loading'), 'error' => __('architect::architect.command_menu_error'), 'hint' => __('architect::architect.command_menu_hint'),
        ],
    ];
@endphp
{{-- A text input with a filtered list of options: choose one, or several with `multiple`; `allow-custom` also accepts text that is not an
     option. Filtering covers the rendered options unless `source` names a URL answering JSON options for `?q=` (the server filters and must authorise
     the request; a remote value should come with its option so its label can be shown). Posts as name (or name[]) and dispatches architect:combobox:change { name, value }.
     Give it an `id` to attach a visible <label for>. --}}
<div {{ $attributes->class(['arch-combobox']) }} wire:ignore x-data="architectOptionCombobox(@js($__options))" x-on:focusout="focusout($event)">
    <div class="arch-combobox__control" x-on:click="$refs.input.focus()">
        <template x-for="chip in chips" :key="chip.value">
            <span class="arch-combobox__chip">
                <span x-text="chip.label"></span>
                <button type="button" class="arch-combobox__remove" tabindex="-1" x-bind:aria-label="@js(__('architect::architect.combobox_remove')).replace(':label', chip.label)" x-on:click.stop="remove(chip.value)" @disabled($disabled)><i class="fas fa-xmark" aria-hidden="true"></i></button>
            </span>
        </template>
        <input type="text" x-ref="input" class="arch-combobox__input" @if ($id) id="{{ $id }}" @endif role="combobox" aria-autocomplete="list" autocomplete="off" spellcheck="false"
               aria-label="{{ $label }}" @if ($placeholder !== null) placeholder="{{ $placeholder }}" @endif @disabled($disabled)
               x-bind:aria-expanded="open ? 'true' : 'false'" x-bind:aria-controls="id + '-list'" x-bind:aria-activedescendant="open && active >= 0 ? optionId(active) : null"
               x-model="query" x-on:input="input()" x-on:click="show()" x-on:keydown="key($event)">
        <button type="button" class="arch-combobox__toggle" tabindex="-1" aria-label="{{ __('architect::architect.combobox_show') }}" @disabled($disabled)
                x-on:click.stop="open ? close() : (show(), $refs.input.focus())"><i class="fas fa-chevron-down" aria-hidden="true"></i></button>
    </div>
    <div class="arch-combobox__list" role="listbox" x-show="open" x-cloak x-bind:id="id + '-list'" x-bind:aria-busy="status === 'loading' ? 'true' : 'false'" aria-label="{{ $label }}" @if ($multiple) aria-multiselectable="true" @endif>
        <template x-for="group in groups" :key="group.label">
            <div role="group" x-bind:aria-label="group.label || null">
                <div class="arch-command__heading" x-show="group.label" x-text="group.label" aria-hidden="true"></div>
                <template x-for="entry in group.items" :key="entry.item.value">
                    <div class="arch-command__option" role="option" x-bind:id="optionId(entry.index)" x-bind:aria-selected="isSelected(entry.item) ? 'true' : 'false'"
                         x-bind:aria-disabled="entry.item.disabled ? 'true' : null" x-bind:data-active="active === entry.index ? 'true' : null"
                         x-on:mousedown.prevent x-on:click="choose(entry.item)" x-on:mousemove="if (!entry.item.disabled) active = entry.index">
                        <span class="arch-command__option-text">
                            <span x-text="entry.item.label"></span>
                            <span class="arch-command__description" x-show="entry.item.description" x-text="entry.item.description"></span>
                        </span>
                        <i class="fas fa-check arch-combobox__check" x-show="isSelected(entry.item)" aria-hidden="true"></i>
                    </div>
                </template>
            </div>
        </template>
        <div class="arch-command__empty" x-show="statusMessage !== ''" x-text="statusMessage" data-status></div>
        <div class="arch-command__empty" x-show="isEmpty">{{ __('architect::architect.command_menu_empty') }}</div>
    </div>
    <template x-for="field in fields()" :key="field.name + field.value"><input type="hidden" x-bind:name="field.name" x-bind:value="field.value"></template>
    <span class="arch-sr-only" role="status" aria-live="polite" x-text="announcement"></span>
</div>
