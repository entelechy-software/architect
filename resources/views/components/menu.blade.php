@props(['label', 'items', 'name' => '', 'align' => 'start', 'color' => 'secondary', 'variant' => 'outline', 'bar' => false, 'iconOnly' => false, 'icon' => null])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A menu requires a non-empty label.');
    }
    if (! is_string($name) || ($name !== '' && preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1)) {
        throw new \InvalidArgumentException('A menu name must be letters, digits, hyphens and underscores, starting with a letter.');
    }
    $align = \Entelechy\Architect\Support\Style\LayoutOptions::choice('align', $align, ['start', 'end']);
    $color = \Entelechy\Architect\Support\Style\LayoutOptions::choice('color', $color, ['primary', 'secondary', 'danger']);
    $variant = \Entelechy\Architect\Support\Style\LayoutOptions::choice('variant', $variant, ['solid', 'outline', 'ghost']);
    foreach (['bar' => $bar, 'iconOnly' => $iconOnly] as $__option => $__flag) {
        if (! is_bool($__flag)) {
            throw new \InvalidArgumentException("A menu {$__option} option must be true or false.");
        }
    }
    if ($icon !== null && (! is_string($icon) || preg_match('/^[a-z0-9 _-]{1,60}$/D', $icon) !== 1)) {
        throw new \InvalidArgumentException('A menu icon must be a Font Awesome class list.');
    }
    $__items = \Entelechy\Architect\Elemental\MenuItems::normalise($items);
    $__id = 'arch-menu-'.substr(md5($name.$label.json_encode($__items)), 0, 8);
@endphp
{{-- (keyup.space.prevent: the keydown already acted, and a button would otherwise click again on keyup, undoing it.)
     A button that opens a menu of actions, with submenus. Items: see Elemental\MenuItems. Choosing one dispatches architect:menu:select
     { name, value, checked } and, when the item has `event`, that window event. Links navigate normally. --}}
<div {{ $attributes->class(['arch-menu']) }} data-arch-menu @if ($bar) role="none" @endif x-data="architectMenu(@js(['name' => $name, 'bar' => $bar]))"
     x-on:click.outside="if (open) closeMenu(false)" x-on:architect:menu:open="openMenu($event.detail?.focus ?? 'first')">
    <button type="button" id="{{ $__id }}-trigger" class="arch-button arch-menu__trigger" data-variant="{{ $variant }}" data-color="{{ $color }}" x-ref="trigger"
            aria-haspopup="menu" x-bind:aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $__id }}"
            @if ($bar) role="menuitem" data-menubar-trigger tabindex="-1" @endif
            @if ($iconOnly) aria-label="{{ $label }}" @endif
            x-on:click="toggle()" x-on:keydown="triggerKey($event)" x-on:keyup.space.prevent>
        @if ($icon)<i class="{{ $icon }}" aria-hidden="true"></i>@endif
        @unless ($iconOnly)<span>{{ $label }}</span><i class="fas fa-chevron-down arch-menu__caret" aria-hidden="true"></i>@endunless
    </button>
    <ul id="{{ $__id }}" role="menu" class="arch-menu__list" data-align="{{ $align }}" x-ref="list" x-show="open" x-cloak aria-labelledby="{{ $__id }}-trigger"
        x-on:keydown="key($event)" x-on:click="activate($event)" x-on:mouseover="hoverIn($event)">
        @include('architect::elemental.menu-items', ['items' => $__items])
    </ul>
</div>
