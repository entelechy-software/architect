@props(['value', 'label', 'size' => 256, 'foreground' => '#000000', 'background' => '#ffffff', 'correction' => 'M'])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A code glyph requires a non-empty accessible label.');
    }
    $src = \Entelechy\Architect\Elemental\CodeGlyph::svgDataUri($value, $size, $foreground, $background, $correction);
@endphp
<img {{ $attributes->class(['arch-code-glyph'])->merge(['src' => $src, 'alt' => $label, 'width' => $size, 'height' => $size]) }}>
