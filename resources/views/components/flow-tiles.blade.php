@props(['columns' => 1, 'medium' => null, 'large' => null, 'gap' => 'md'])
@php
    $columns = \Entelechy\Architect\Support\Style\LayoutOptions::columns('columns', $columns);
    $medium = \Entelechy\Architect\Support\Style\LayoutOptions::columns('medium', $medium ?? $columns);
    $large = \Entelechy\Architect\Support\Style\LayoutOptions::columns('large', $large ?? $medium);
    $gap = \Entelechy\Architect\Support\Style\LayoutOptions::choice('gap', $gap, ['none', 'xs', 'sm', 'md', 'lg', 'xl']);
@endphp
<div {{ $attributes->class(['arch-flow-tiles'])->merge([
    'data-gap' => $gap,
    'style' => "--arch-tiles-columns: {$columns}; --arch-tiles-medium: {$medium}; --arch-tiles-large: {$large};",
]) }}>{{ $slot }}</div>
