@props(['edge' => 'top', 'offset' => 0, 'enabled' => true])
@php
    $edge = \Entelechy\Architect\Support\Style\LayoutOptions::choice('edge', $edge, ['top', 'bottom', 'start', 'end']);
    if (! is_int($offset) || $offset < 0 || $offset > 1024) {
        throw new \InvalidArgumentException('Invalid offset; expected an integer from 0 to 1024 pixels.');
    }
    if (! is_bool($enabled)) {
        throw new \InvalidArgumentException('Invalid enabled; expected a boolean.');
    }
@endphp
<div {{ $attributes->class(['arch-scroll-pin'])->merge([
    'data-edge' => $edge,
    'data-enabled' => $enabled ? 'true' : 'false',
    'style' => "--arch-scroll-pin-offset: {$offset}px;",
]) }}>{{ $slot }}</div>
