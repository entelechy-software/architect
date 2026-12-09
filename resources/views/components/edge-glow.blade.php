@props(['color' => 'primary', 'width' => 2, 'duration' => 2000, 'animate' => true])
@php
    $color = \Entelechy\Architect\Support\Style\LayoutOptions::choice('color', $color, ['primary', 'success', 'warning', 'danger', 'info']);
    if (! is_int($width) || $width < 1 || $width > 8) {
        throw new \InvalidArgumentException('Invalid width; expected an integer from 1 to 8 pixels.');
    }
    if (! is_int($duration) || $duration < 500 || $duration > 10000) {
        throw new \InvalidArgumentException('Invalid duration; expected an integer from 500 to 10000 milliseconds.');
    }
    if (! is_bool($animate)) {
        throw new \InvalidArgumentException('Invalid animate; expected a boolean.');
    }
    $animate = $animate && config('architect.animations', true);
@endphp
<div {{ $attributes->class(['arch-edge-glow'])->merge([
    'data-color' => $color,
    'data-animate' => $animate ? 'true' : 'false',
    'style' => "--arch-edge-glow-width: {$width}px; --arch-edge-glow-duration: {$duration}ms;",
]) }}>{{ $slot }}</div>
