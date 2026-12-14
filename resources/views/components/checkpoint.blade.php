@props(['name', 'label', 'restoreLabel' => null, 'current' => false])
@php
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A checkpoint requires a name of letters, digits, hyphens and underscores, starting with a letter.');
    }
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A checkpoint requires a non-empty label.');
    }
    if ($restoreLabel !== null && (! is_string($restoreLabel) || trim($restoreLabel) === '')) {
        throw new \InvalidArgumentException('A checkpoint restore label must be a non-empty string or null.');
    }
    if (! is_bool($current)) {
        throw new \InvalidArgumentException('A checkpoint current option must be true or false.');
    }
@endphp
{{-- A point in a conversation to return to. Restore dispatches architect:checkpoint:restore { name }; the host does the restoring (and should authorise it). --}}
<div {{ $attributes->class(['arch-checkpoint']) }} role="separator" aria-label="{{ $label }}" @if ($current) data-current="true" @endif x-data>
    <span class="arch-checkpoint__line" aria-hidden="true"></span>
    <span class="arch-checkpoint__label" aria-hidden="true"><i class="fas fa-bookmark"></i> {{ $label }}</span>
    @if ($current)
        <span class="arch-checkpoint__current">{{ __('architect::architect.checkpoint_current') }}</span>
    @else
        <button type="button" class="arch-checkpoint__restore" aria-label="{{ ($restoreLabel ?? __('architect::architect.checkpoint_restore')).': '.$label }}"
                x-on:click="$dispatch('architect:checkpoint:restore', { name: @js($name) })">{{ $restoreLabel ?? __('architect::architect.checkpoint_restore') }}</button>
    @endif
    <span class="arch-checkpoint__line" aria-hidden="true"></span>
</div>
