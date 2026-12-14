@props(['label' => null, 'variant' => 'divider'])
@php
    $variant = \Entelechy\Architect\Support\Style\LayoutOptions::choice('variant', $variant, ['divider', 'note']);
    if ($label !== null && (! is_string($label) || trim($label) === '')) {
        throw new \InvalidArgumentException('A marker label must be a non-empty string or null.');
    }
    if ($variant === 'note' && $label === null && trim((string) $slot) === '') {
        throw new \InvalidArgumentException('A note marker requires a label or content.');
    }
@endphp
{{-- A labelled divider between turns (a date, "unread messages") or a short note inside the flow. --}}
{{-- A note's content must stay readable, so only the divider is a separator (whose children assistive technology ignores). --}}
<div {{ $attributes->class(['arch-marker']) }} data-variant="{{ $variant }}"
     @if ($variant === 'note') role="note" @else role="separator" @if ($label !== null) aria-label="{{ $label }}" @endif @endif>
    <span class="arch-marker__line" aria-hidden="true"></span>
    @if ($label !== null || trim((string) $slot) !== '')<span class="arch-marker__label" @if ($variant === 'divider') aria-hidden="true" @endif>{{ $label ?? $slot }}</span><span class="arch-marker__line" aria-hidden="true"></span>@endif
</div>
