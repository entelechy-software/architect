{{-- Recursive items of <x-architect::menu>. $items are normalised by Elemental\MenuItems. --}}
@foreach ($items as $__item)
    @if ($__item['type'] === 'separator')
        <li role="separator" class="arch-menu__separator"></li>
    @elseif ($__item['type'] === 'heading')
        <li role="presentation" class="arch-menu__heading">{{ $__item['label'] }}</li>
    @elseif ($__item['type'] === 'submenu')
        <li role="none" class="arch-menu__sub">
            <button type="button" role="menuitem" tabindex="-1" class="arch-menu__item" aria-haspopup="menu" aria-expanded="false" @disabled($__item['disabled'])
                    @if ($__item['disabled']) aria-disabled="true" @endif>
                @if ($__item['icon'])<i class="{{ $__item['icon'] }} arch-menu__icon" aria-hidden="true"></i>@endif
                <span class="arch-menu__label">{{ $__item['label'] }}</span>
                <i class="fas fa-chevron-right arch-menu__chevron arch-directional-icon" aria-hidden="true"></i>
            </button>
            <ul role="menu" class="arch-menu__list arch-menu__list--sub" hidden aria-label="{{ $__item['label'] }}">
                @include('architect::elemental.menu-items', ['items' => $__item['children']])
            </ul>
        </li>
    @else
        <li role="none">
            @php
                $__role = $__item['type'] === 'checkbox' ? 'menuitemcheckbox' : 'menuitem';
                $__attrs = ($__item['disabled'] ? ' aria-disabled="true"' : '').($__item['type'] === 'checkbox' ? ' aria-checked="'.($__item['checked'] ? 'true' : 'false').'"' : '');
            @endphp
            @if ($__item['href'] !== null && ! $__item['disabled'])
                <a role="{{ $__role }}" tabindex="-1" class="arch-menu__item" href="{{ $__item['href'] }}" @if ($__item['value'] !== null) data-value="{{ $__item['value'] }}" @endif @if ($__item['event']) data-event="{{ $__item['event'] }}" @endif>
            @else
                <button type="button" role="{{ $__role }}" tabindex="-1" class="arch-menu__item" @if ($__item['danger']) data-color="danger" @endif @disabled($__item['disabled']) {!! $__attrs !!}
                        @if ($__item['value'] !== null) data-value="{{ $__item['value'] }}" @endif @if ($__item['event']) data-event="{{ $__item['event'] }}" @endif>
            @endif
                @if ($__item['type'] === 'checkbox')<i class="fas fa-check arch-menu__check" aria-hidden="true"></i>@elseif ($__item['icon'])<i class="{{ $__item['icon'] }} arch-menu__icon" aria-hidden="true"></i>@endif
                <span class="arch-menu__label">{{ $__item['label'] }}</span>
                @if ($__item['shortcut'])<kbd class="arch-menu__shortcut">{{ $__item['shortcut'] }}</kbd>@endif
            @if ($__item['href'] !== null && ! $__item['disabled'])</a>@else</button>@endif
        </li>
    @endif
@endforeach
