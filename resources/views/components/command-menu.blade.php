@props(['label', 'name', 'items' => [], 'placeholder' => null, 'id' => null, 'source' => null, 'param' => 'q', 'minChars' => 1, 'debounce' => 250])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A command menu requires a non-empty accessible label.');
    }
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A command menu requires a name of letters, digits, hyphens and underscores, starting with a letter.');
    }
    if ($placeholder !== null && ! is_string($placeholder)) {
        throw new \InvalidArgumentException('A command menu placeholder must be a string or null.');
    }
    $__remote = \Entelechy\Architect\Elemental\ChoiceItems::remote($source, $param, $minChars, $debounce);
    $__options = [
        'name' => $name,
        'items' => \Entelechy\Architect\Elemental\ChoiceItems::normalise($items, $__remote !== null),
        ...($__remote ?? []),
        'labels' => [
            'empty' => __('architect::architect.command_menu_empty'), 'result' => __('architect::architect.command_menu_result'), 'results' => __('architect::architect.command_menu_results'),
            'loading' => __('architect::architect.command_menu_loading'), 'error' => __('architect::architect.command_menu_error'), 'hint' => __('architect::architect.command_menu_hint'),
        ],
    ];
@endphp
{{-- A filterable list of commands. Focus stays in the input; arrows, Home and End move the highlight, Enter chooses, Escape clears the text.
     Choosing dispatches architect:command:select { name, value } (and the option's `event`), or follows its `href`. It is inline: place it in a
     popover, modal or drawer for a palette. Filtering covers the rendered options, unless `source` names a URL that answers JSON options for `?q=`
     (see the docs): then the server filters, and must authorise the request. --}}
<div {{ $attributes->class(['arch-command']) }} x-data="architectCommand(@js($__options))">
    <div class="arch-command__search">
        <i class="fas fa-magnifying-glass arch-command__icon" aria-hidden="true"></i>
        <input type="text" class="arch-command__input" @if ($id) id="{{ $id }}" @endif role="combobox" aria-expanded="true" aria-autocomplete="list" autocomplete="off" spellcheck="false"
               aria-label="{{ $label }}" placeholder="{{ $placeholder ?? __('architect::architect.command_menu_placeholder') }}"
               x-bind:aria-controls="id + '-list'" x-bind:aria-activedescendant="active >= 0 ? optionId(active) : null"
               x-model="query" x-on:input="input()" x-on:keydown="key($event)">
    </div>
    <div class="arch-command__list" role="listbox" aria-label="{{ $label }}" x-bind:id="id + '-list'" x-bind:aria-busy="status === 'loading' ? 'true' : 'false'">
        <template x-for="group in groups" :key="group.label">
            <div class="arch-command__group" role="group" x-bind:aria-label="group.label || null">
                <div class="arch-command__heading" x-show="group.label" x-text="group.label" aria-hidden="true"></div>
                <template x-for="entry in group.items" :key="entry.item.value">
                    <div class="arch-command__option" role="option" x-bind:id="optionId(entry.index)"
                         x-bind:aria-selected="active === entry.index ? 'true' : 'false'" x-bind:aria-disabled="entry.item.disabled ? 'true' : null"
                         x-bind:data-active="active === entry.index ? 'true' : null"
                         x-on:click="choose(entry.item)" x-on:mousemove="if (!entry.item.disabled) active = entry.index">
                        <i class="arch-command__option-icon" x-show="entry.item.icon" x-bind:class="entry.item.icon" aria-hidden="true"></i>
                        <span class="arch-command__option-text">
                            <span x-text="entry.item.label"></span>
                            <span class="arch-command__description" x-show="entry.item.description" x-text="entry.item.description"></span>
                        </span>
                        <kbd class="arch-command__shortcut" x-show="entry.item.shortcut" x-text="entry.item.shortcut"></kbd>
                    </div>
                </template>
            </div>
        </template>
        <div class="arch-command__empty" x-show="statusMessage !== ''" x-text="statusMessage" data-status></div>
        <div class="arch-command__empty" x-show="isEmpty">{{ __('architect::architect.command_menu_empty') }}</div>
    </div>
    <span class="arch-sr-only" role="status" aria-live="polite" x-text="announcement"></span>
</div>
