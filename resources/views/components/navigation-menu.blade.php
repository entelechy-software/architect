@props(['label', 'items'])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A navigation menu requires a non-empty accessible label.');
    }
    $__items = \Entelechy\Architect\Elemental\NavigationMenuItems::normalise($items);
@endphp
{{-- A site's main navigation. An item is a link, or a button that discloses a panel of grouped links (ARIA disclosure navigation, not an
     application menu): Tab moves through the links; Left/Right move between top-level items, Down opens a panel, Escape closes it. --}}
<nav {{ $attributes->class(['arch-navigation-menu']) }} aria-label="{{ $label }}" x-data="architectNavigationMenu()"
     x-on:click.outside="close()" x-on:focusout="focusout($event)" x-on:mouseleave="hoverOut()">
    <ul class="arch-navigation-menu__list" x-on:keydown="rowKey($event)">
        @foreach ($__items as $__i => $__item)
            <li class="arch-navigation-menu__item">
                @if ($__item['panel'] === null)
                    <a class="arch-navigation-menu__link" data-nav-item href="{{ $__item['href'] }}" @if ($__item['active']) aria-current="page" @endif x-on:mouseenter="hoverOut()">{{ $__item['label'] }}</a>
                @else
                    <button type="button" class="arch-navigation-menu__link" data-nav-item data-nav-trigger="{{ $__i }}" aria-controls="arch-nav-panel-{{ $__i }}-{{ substr(md5($label), 0, 6) }}"
                            x-bind:aria-expanded="isOpen({{ $__i }}) ? 'true' : 'false'" x-on:click="toggle({{ $__i }})" x-on:keydown="triggerKey($event, {{ $__i }})"
                            x-on:mouseenter="hoverIn({{ $__i }})">
                        <span>{{ $__item['label'] }}</span><i class="fas fa-chevron-down arch-navigation-menu__caret" aria-hidden="true"></i>
                    </button>
                    <div class="arch-navigation-menu__panel" id="arch-nav-panel-{{ $__i }}-{{ substr(md5($label), 0, 6) }}" data-nav-panel="{{ $__i }}" x-show="isOpen({{ $__i }})" x-cloak
                         x-on:keydown="panelKey($event)" x-on:mouseenter="keepOpen()">
                        @foreach ($__item['panel'] as $__group)
                            <div class="arch-navigation-menu__group">
                                @if ($__group['heading'] !== null)<div class="arch-navigation-menu__heading">{{ $__group['heading'] }}</div>@endif
                                <ul class="arch-navigation-menu__links">
                                    @foreach ($__group['links'] as $__link)
                                        <li>
                                            <a class="arch-navigation-menu__panel-link" href="{{ $__link['href'] }}" @if ($__link['active']) aria-current="page" @endif>
                                                @if ($__link['icon'])<i class="{{ $__link['icon'] }} arch-navigation-menu__icon" aria-hidden="true"></i>@endif
                                                <span class="arch-navigation-menu__link-text">
                                                    <span class="arch-navigation-menu__link-label">{{ $__link['label'] }}</span>
                                                    @if ($__link['description'])<span class="arch-navigation-menu__description">{{ $__link['description'] }}</span>@endif
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
</nav>
