@props(['label', 'placement' => 'end', 'startTarget' => null, 'startLabel' => null])
@php
    $placement = \Entelechy\Architect\Support\Style\LayoutOptions::choice('placement', $placement, ['start', 'end']);
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A quick dock requires a non-empty label.');
    }
    if ($startTarget !== null && (! is_string($startTarget) || preg_match('/^[A-Za-z][A-Za-z0-9_:.-]*$/', $startTarget) !== 1)) {
        throw new \InvalidArgumentException('The quick dock start target must be an element ID.');
    }
    if ($startTarget !== null && (! is_string($startLabel) || trim($startLabel) === '')) {
        throw new \InvalidArgumentException('A quick dock start target requires a non-empty label.');
    }
@endphp
<nav {{ $attributes->class(['arch-quick-dock']) }} data-placement="{{ $placement }}" aria-label="{{ $label }}" x-data="architectQuickDock">
    {{ $slot }}
    @if ($startTarget !== null)
        <a class="arch-button arch-quick-dock__return" data-variant="solid" data-color="primary" href="#{{ $startTarget }}">{{ $startLabel }}</a>
    @endif
</nav>
