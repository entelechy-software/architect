@props([
    'variant' => 'spinner',
    'size' => 'md',
    'color' => 'primary',
])

<div {{ $attributes->merge(['class' => 'arch-loader', 'role' => 'status', 'aria-label' => __('Loading')]) }}
     data-variant="{{ $variant }}"
     data-size="{{ $size }}"
     data-color="{{ $color }}">
</div>
