@props([
    'items' => [],
])

<nav {{ $attributes->merge(['class' => 'arch-breadcrumbs', 'aria-label' => __('Breadcrumb')]) }}>
    @if ($slot->isNotEmpty())
        {{ $slot }}
    @else
        @foreach ($items as $item)
            @php
                $hasMenu = ! empty($item['menu']);
                $isCurrent = empty($item['url']);
            @endphp

            @if ($hasMenu)
                <span class="arch-breadcrumb-item arch-breadcrumb-item--dropdown"
                      x-data="{
                          open: false,
                          focusItem(index) {
                              const items = Array.from(this.$refs.menu.querySelectorAll('[role=menuitem]'));
                              if (items.length) items[(index + items.length) % items.length].focus();
                          },
                          showMenu(index) {
                              this.open = true;
                              this.$nextTick(() => { if (this.open) this.focusItem(index) });
                          },
                          moveFocus(offset) {
                              const items = Array.from(this.$refs.menu.querySelectorAll('[role=menuitem]'));
                              this.focusItem(items.indexOf(document.activeElement) + offset);
                          },
                          closeMenu() {
                              this.open = false;
                              this.$refs.toggle.focus();
                          }
                      }"
                      @click.outside="open = false"
                      @focusout="if (! $el.contains($event.relatedTarget)) open = false"
                      @keydown.escape="if (open) { $event.preventDefault(); $event.stopPropagation(); closeMenu() }">
                    @if (! $isCurrent)
                        <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                    @else
                        <span data-current="true" aria-current="page">{{ $item['title'] }}</span>
                    @endif

                    <button type="button"
                            class="arch-breadcrumb-item__toggle"
                            x-ref="toggle"
                            aria-label="{{ __('Open :title menu', ['title' => $item['title']]) }}"
                            aria-haspopup="menu"
                            :aria-expanded="open"
                            @click.prevent="open ? closeMenu() : showMenu(0)"
                            @keydown.down.prevent="showMenu(0)"
                            @keydown.up.prevent="showMenu(-1)">
                        <i class="fas fa-chevron-down" aria-hidden="true"></i>
                    </button>

                    <ul class="arch-breadcrumb-item__menu"
                        x-ref="menu"
                        x-show="open"
                        x-cloak
                        @keydown.down.prevent.stop="moveFocus(1)"
                        @keydown.up.prevent.stop="moveFocus(-1)"
                        @keydown.home.prevent.stop="focusItem(0)"
                        @keydown.end.prevent.stop="focusItem(-1)"
                        x-transition:enter="transition ease-out duration-100"
                        x-transition:leave="transition ease-in duration-75"
                        role="menu">
                        @foreach ($item['menu'] as $menuItem)
                            <li role="none">
                                <a role="menuitem" tabindex="-1" href="{{ $menuItem['url'] ?? '#' }}">
                                    {{ $menuItem['title'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </span>
            @else
                <span class="arch-breadcrumb-item"
                      @if ($isCurrent) data-current="true" aria-current="page" @endif>
                    @if (! $isCurrent)
                        <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                    @else
                        {{ $item['title'] }}
                    @endif
                </span>
            @endif
        @endforeach
    @endif
</nav>
