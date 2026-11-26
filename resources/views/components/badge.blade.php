@props([
    'color'   => 'gray',
    'variant' => 'soft',
    'size'    => 'md',
])

<span data-color="{{ $color }}"
      data-variant="{{ $variant }}"
      data-size="{{ $size }}"
      {{ $attributes->merge(['class' => 'arch-badge']) }}>
    {{ $slot }}
</span>
