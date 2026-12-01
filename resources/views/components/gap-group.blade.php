@props(['gap' => 'md', 'direction' => 'vertical'])
@php
    $gap = \Entelechy\Architect\Support\Style\LayoutOptions::choice('gap', $gap, ['none', 'xs', 'sm', 'md', 'lg', 'xl']);
    $direction = \Entelechy\Architect\Support\Style\LayoutOptions::choice('direction', $direction, ['vertical', 'horizontal']);
@endphp
<div {{ $attributes->class(['arch-gap-group'])->merge(['data-gap' => $gap, 'data-direction' => $direction]) }}>{{ $slot }}</div>
