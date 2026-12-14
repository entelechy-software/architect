@props(['ratio' => '16/9'])
@php
    // Accepts 16/9, 16:9 or a positive number such as 1.5.
    if (is_int($ratio) || is_float($ratio)) {
        $ratio = (string) $ratio;
    }
    if (! is_string($ratio) || preg_match('/^(\d{1,4}(?:\.\d{1,4})?)\s*(?:[\/:]\s*(\d{1,4}(?:\.\d{1,4})?))?$/D', trim($ratio), $__parts) !== 1
        || (float) $__parts[1] <= 0 || (isset($__parts[2]) && (float) $__parts[2] <= 0)) {
        throw new \InvalidArgumentException('An aspect ratio must be a positive number or width/height such as 16/9.');
    }
    $__value = $__parts[1].(isset($__parts[2]) ? ' / '.$__parts[2] : '');
@endphp
<div {{ $attributes->class(['arch-aspect-ratio']) }} style="--arch-aspect-ratio: {{ $__value }}">{{ $slot }}</div>
