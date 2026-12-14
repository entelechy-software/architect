@props(['label', 'orientation' => 'vertical', 'height' => null])
@php
    $orientation = \Entelechy\Architect\Support\Style\LayoutOptions::choice('orientation', $orientation, ['vertical', 'horizontal', 'both']);
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A scroll area requires a non-empty accessible label.');
    }
    // A CSS length such as 18rem, 320px or 60vh; anything else could break out of the style attribute.
    if ($height !== null && (! is_string($height) || preg_match('/^\d{1,4}(?:\.\d{1,3})?(?:px|rem|em|vh|dvh|%)$/D', $height) !== 1)) {
        throw new \InvalidArgumentException('A scroll area height must be a CSS length such as 18rem.');
    }
@endphp
{{-- Focusable so keyboard users can scroll it; the label names the region for assistive technology. --}}
<div {{ $attributes->class(['arch-scroll-area']) }} role="region" tabindex="0" aria-label="{{ $label }}" data-orientation="{{ $orientation }}"
     @if ($height !== null) style="--arch-scroll-area-height: {{ $height }}" @endif>{{ $slot }}</div>
