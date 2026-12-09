@props([
    'label',
    'color' => 'gray',
    'variant' => 'soft',
    'size' => 'md',
    'selectable' => false,
    'selected' => false,
    'dismissible' => false,
    'disabled' => false,
])
@php
    $color = \Entelechy\Architect\Support\Style\LayoutOptions::choice('color', $color, ['gray', 'primary', 'success', 'warning', 'danger', 'info']);
    $variant = \Entelechy\Architect\Support\Style\LayoutOptions::choice('variant', $variant, ['soft', 'solid', 'outline']);
    $size = \Entelechy\Architect\Support\Style\LayoutOptions::choice('size', $size, ['sm', 'md']);
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A status pill requires a non-empty label.');
    }
    if ($selected && ! $selectable) {
        throw new \InvalidArgumentException('Only a selectable status pill can start selected.');
    }
@endphp
<span {{ $attributes->class(['arch-badge', 'arch-status-pill']) }}
      data-color="{{ $color }}" data-variant="{{ $variant }}" data-size="{{ $size }}"
      @if ($selectable || $dismissible) x-data="{ selected: @js((bool) $selected) }" @endif>
    @if ($selectable)
        <button type="button" class="arch-status-pill__select"
                aria-pressed="{{ $selected ? 'true' : 'false' }}"
                x-bind:aria-pressed="selected.toString()"
                x-on:click="selected = !selected; $dispatch('architect:status-pill-select', { selected })"
                @disabled($disabled)>{{ $label }}</button>
    @else
        <span>{{ $label }}</span>
    @endif
    @if ($dismissible)
        <button type="button" class="arch-status-pill__dismiss"
                aria-label="{{ __('architect::architect.status_pill_remove', ['label' => $label]) }}"
                x-on:click="$dispatch('architect:status-pill-dismiss')"
                @disabled($disabled)><span aria-hidden="true">&times;</span></button>
    @endif
</span>
