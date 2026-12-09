@props(['label'])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A quick dock group requires a non-empty label.');
    }
@endphp
<div {{ $attributes->class(['arch-quick-dock__group']) }} role="group" aria-label="{{ $label }}">{{ $slot }}</div>
