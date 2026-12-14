{{-- Items of <x-architect::sidebar-layout>, normalised by Elemental\NavItems. --}}
@foreach ($items as $__nav)
    @if ($__nav['type'] === 'heading')
        <li class="arch-sidebar__heading" role="presentation">{{ $__nav['label'] }}</li>
    @elseif ($__nav['type'] === 'group')
        @php $__open = collect($__nav['children'])->contains(fn ($child) => $child['active']); @endphp
        <li>
            <details class="arch-sidebar__group" @if ($__open) open @endif>
                <summary class="arch-sidebar__link" title="{{ $__nav['label'] }}">
                    @if ($__nav['icon'])<i class="{{ $__nav['icon'] }} arch-sidebar__icon" aria-hidden="true"></i>@endif
                    <span class="arch-sidebar__label">{{ $__nav['label'] }}</span>
                    <i class="fas fa-chevron-down arch-sidebar__chevron" aria-hidden="true"></i>
                </summary>
                <ul class="arch-sidebar__list arch-sidebar__list--nested">@include('architect::elemental.nav-items', ['items' => $__nav['children']])</ul>
            </details>
        </li>
    @else
        <li>
            @if ($__nav['disabled'])
                <span class="arch-sidebar__link" aria-disabled="true">
            @else
                <a class="arch-sidebar__link" href="{{ $__nav['href'] }}" title="{{ $__nav['label'] }}" @if ($__nav['active']) aria-current="page" @endif>
            @endif
                @if ($__nav['icon'])<i class="{{ $__nav['icon'] }} arch-sidebar__icon" aria-hidden="true"></i>@endif
                <span class="arch-sidebar__label">{{ $__nav['label'] }}</span>
                @if ($__nav['badge'] !== null)<span class="arch-badge arch-sidebar__badge" data-color="gray" data-size="sm">{{ $__nav['badge'] }}</span>@endif
            @if ($__nav['disabled'])</span>@else</a>@endif
        </li>
    @endif
@endforeach
