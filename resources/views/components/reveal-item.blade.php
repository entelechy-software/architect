@aware(['architectRevealExclusive' => false, 'architectRevealName' => null])
@props(['title', 'open' => false, 'disabled' => false])
@php
    if (! is_string($title) || trim($title) === '') {
        throw new \InvalidArgumentException('A reveal item requires a non-empty title.');
    }
    if ($disabled && $open) {
        throw new \InvalidArgumentException('A disabled reveal item cannot start open.');
    }
@endphp
@if ($disabled)
    <div {{ $attributes->class(['arch-reveal-item']) }}>
        <button type="button" class="arch-reveal-item__summary" disabled>{{ $title }}</button>
    </div>
@else
    <details {{ $attributes->class(['arch-reveal-item']) }} @if ($architectRevealExclusive) name="{{ $architectRevealName }}" @endif @if ($open) open @endif>
        <summary class="arch-reveal-item__summary">{{ $title }}</summary>
        <div class="arch-reveal-item__body">{{ $slot }}</div>
    </details>
@endif
