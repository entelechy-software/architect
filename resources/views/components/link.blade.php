@props([
    'href'      => '#',
    'external'  => false,
    'icon'      => null,
    'color'     => null,
    'underline' => null,
])

@php
    // `color` is the semantic vocabulary (see ColorName); `underline` is always (the default), hover or none.
    $linkColor = \Entelechy\Architect\Support\Style\ColorName::resolve($color, ['primary', 'secondary', 'success', 'warning', 'danger', 'info', 'gray'], 'link');
    $linkUnderline = in_array($underline, ['always', 'hover', 'none'], true) ? $underline : null;

    if ($underline !== null && $linkUnderline === null && config('app.debug')) {
        throw new \InvalidArgumentException("'".(is_scalar($underline) ? $underline : gettype($underline))."' is not a valid underline for link (always, hover, none).");
    }
@endphp

<a href="{{ $href }}"
   @if($linkColor) data-color="{{ $linkColor }}" @endif
   @if($linkUnderline) data-underline="{{ $linkUnderline }}" @endif
   @if($external) target="_blank" rel="noopener noreferrer" @endif
   {{ $attributes->merge(['class' => 'arch-link']) }}>@if($icon)<i class="{{ $icon }}"></i> @endif{{ trim((string) $slot) }}@if($external) <i class="fas fa-external-link" style="font-size:0.75em;"></i>@endif</a>