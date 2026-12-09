@props(['columns' => 1, 'medium' => null, 'large' => null, 'gap' => 'md', 'variant' => 'plain'])
@php
    $columns = \Entelechy\Architect\Support\Style\LayoutOptions::columns('columns', $columns);
    $medium = \Entelechy\Architect\Support\Style\LayoutOptions::columns('medium', $medium ?? $columns);
    $large = \Entelechy\Architect\Support\Style\LayoutOptions::columns('large', $large ?? $medium);
    $gap = \Entelechy\Architect\Support\Style\LayoutOptions::choice('gap', $gap, ['none', 'xs', 'sm', 'md', 'lg', 'xl']);
    $variant = \Entelechy\Architect\Support\Style\LayoutOptions::choice('variant', $variant, ['plain', 'bordered']);
@endphp
<dl {{ $attributes->class(['arch-fact-sheet', 'arch-cell-matrix'])->merge(['data-gap' => $gap, 'data-variant' => $variant, 'style' => "--arch-matrix-columns: {$columns}; --arch-matrix-medium: {$medium}; --arch-matrix-large: {$large};"]) }}>{{ $slot }}</dl>
