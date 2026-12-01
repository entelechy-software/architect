@props(['columns' => 1, 'medium' => null, 'large' => null, 'gap' => 'md'])
@php
    $columns = \Entelechy\Architect\Support\Style\LayoutOptions::columns('columns', $columns);
    $medium = \Entelechy\Architect\Support\Style\LayoutOptions::columns('medium', $medium ?? $columns);
    $large = \Entelechy\Architect\Support\Style\LayoutOptions::columns('large', $large ?? $medium);
    $gap = \Entelechy\Architect\Support\Style\LayoutOptions::choice('gap', $gap, ['none', 'xs', 'sm', 'md', 'lg', 'xl']);
@endphp
<div {{ $attributes->class(['arch-cell-matrix'])->merge(['data-gap' => $gap, 'style' => "--arch-matrix-columns: {$columns}; --arch-matrix-medium: {$medium}; --arch-matrix-large: {$large};"]) }}>{{ $slot }}</div>
