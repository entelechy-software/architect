@props(['invalid' => false, 'disabled' => false, 'size' => 'md'])
@php
    foreach (['invalid' => $invalid, 'disabled' => $disabled] as $__option => $__flag) {
        if (! is_bool($__flag)) {
            throw new \InvalidArgumentException("An input group {$__option} option must be true or false.");
        }
    }
    $size = \Entelechy\Architect\Support\Style\LayoutOptions::choice('size', $size, ['sm', 'md']);
@endphp
{{-- One bordered control made of an input (the default slot: an input, select or textarea) with optional `prefix` and `suffix` add-ons:
     text, an icon or a button. The group carries the border and focus ring. Label and error text stay with the field around it; give the
     input its own label or aria-label, and mark it aria-invalid when invalid. --}}
<div {{ $attributes->class(['arch-input-group']) }} data-size="{{ $size }}" @if ($invalid) data-invalid="true" @endif @if ($disabled) data-disabled="true" @endif>
    @isset($prefix)<div class="arch-input-group__addon" data-position="start">{{ $prefix }}</div>@endisset
    <div class="arch-input-group__control">{{ $slot }}</div>
    @isset($suffix)<div class="arch-input-group__addon" data-position="end">{{ $suffix }}</div>@endisset
</div>
