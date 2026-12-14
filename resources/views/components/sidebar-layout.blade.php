@props(['label', 'items', 'name', 'collapsible' => true, 'collapsed' => false, 'storageKey' => null])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A sidebar layout requires a non-empty navigation label.');
    }
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A sidebar layout requires a name of letters, digits, hyphens and underscores, starting with a letter.');
    }
    foreach (['collapsible' => $collapsible, 'collapsed' => $collapsed] as $__option => $__flag) {
        if (! is_bool($__flag)) {
            throw new \InvalidArgumentException("A sidebar layout {$__option} option must be true or false.");
        }
    }
    if ($storageKey !== null && (! is_string($storageKey) || preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,60}$/', $storageKey) !== 1)) {
        throw new \InvalidArgumentException('A sidebar layout storage key must be letters, digits, dots, hyphens and underscores, starting with a letter.');
    }
    $__items = \Entelechy\Architect\Elemental\NavItems::normalise($items);
@endphp
{{-- Navigation beside the page content. On wide screens it is a rail that can collapse to icons (the choice is kept in localStorage when
     `storage-key` is given); on narrow screens it becomes a menu button that opens the same navigation in a drawer. Slots: `header`, `footer`
     (inside the navigation) and the default slot (the page). Mark the current page with `active` on its item. --}}
<div {{ $attributes->class(['arch-sidebar-layout']) }} x-data="architectSidebar(@js(['collapsed' => $collapsed, 'storageKey' => $storageKey, 'name' => $name]))" x-bind:data-collapsed="collapsed ? 'true' : 'false'" data-collapsed="{{ $collapsed ? 'true' : 'false' }}">
    <aside class="arch-sidebar">
        <nav aria-label="{{ $label }}" class="arch-sidebar__nav">
            @isset($header)<div class="arch-sidebar__header">{{ $header }}</div>@endisset
            <ul class="arch-sidebar__list">@include('architect::elemental.nav-items', ['items' => $__items])</ul>
            @isset($footer)<div class="arch-sidebar__footer">{{ $footer }}</div>@endisset
        </nav>
        @if ($collapsible)
            <button type="button" class="arch-sidebar__toggle" x-on:click="toggle()" x-bind:aria-expanded="collapsed ? 'false' : 'true'"
                    x-bind:aria-label="collapsed ? @js(__('architect::architect.sidebar_expand')) : @js(__('architect::architect.sidebar_collapse'))">
                <i class="fas fa-angles-left arch-directional-icon arch-sidebar__toggle-icon" aria-hidden="true"></i>
            </button>
        @endif
    </aside>
    <div class="arch-sidebar-layout__main">
        <div class="arch-sidebar-layout__bar">
            <button type="button" class="arch-button" data-variant="outline" data-color="secondary" x-on:click="$dispatch('architect:drawer:open:sidebar-{{ $name }}')">
                <i class="fas fa-bars" aria-hidden="true"></i><span>{{ __('architect::architect.sidebar_open') }}</span>
            </button>
        </div>
        {{ $slot }}
    </div>
    <x-architect::drawer :name="'sidebar-'.$name" :title="$label" direction="start" class="arch-sidebar-drawer">
        <nav aria-label="{{ $label }}" class="arch-sidebar__nav">
            <ul class="arch-sidebar__list">@include('architect::elemental.nav-items', ['items' => $__items])</ul>
        </nav>
    </x-architect::drawer>
</div>
