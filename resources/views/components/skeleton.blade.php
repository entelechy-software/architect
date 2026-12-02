@props([
    'variant' => 'lines',
    'lines' => 3,
])

<div {{ $attributes->merge(['class' => 'arch-skeleton', 'role' => 'status', 'aria-label' => __('architect::architect.loading')]) }}
     data-variant="{{ $variant }}"
     @if ($variant === 'lines') data-lines="{{ $lines }}" @endif>
    @if ($variant === 'lines')
        @for ($i = 0; $i < $lines; $i++)
            <div class="arch-skeleton__line"></div>
        @endfor
    @endif
</div>
