@props(['gap' => 'md', 'align' => 'center', 'justify' => 'start', 'wrap' => true])
@php
    $gap = \Entelechy\Architect\Support\Style\LayoutOptions::choice('gap', $gap, ['none', 'xs', 'sm', 'md', 'lg', 'xl']);
    $align = \Entelechy\Architect\Support\Style\LayoutOptions::choice('align', $align, ['start', 'center', 'end', 'stretch', 'baseline']);
    $justify = \Entelechy\Architect\Support\Style\LayoutOptions::choice('justify', $justify, ['start', 'center', 'end', 'between', 'around', 'evenly']);
@endphp
<div {{ $attributes->class(['arch-flow-row'])->merge(['data-gap' => $gap, 'data-align' => $align, 'data-justify' => $justify, 'data-wrap' => $wrap ? 'true' : 'false']) }}>{{ $slot }}</div>
