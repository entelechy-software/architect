@props([
    'name' => '',
    'size' => 'md',
    'dismissable' => true,
    'manageFocus' => false,
    'escapeDismissable' => false,
    'modal' => false,
    'outsideDismissable' => true,
    'role' => 'dialog',
])
@php
    if (! in_array($role, ['dialog', 'alertdialog'], true)) {
        throw new \InvalidArgumentException('A modal role must be dialog or alertdialog.');
    }
    // Clicking outside closes only when the modal is dismissable at all and has not opted out of outside clicks
    // (an alert dialog keeps Escape and its buttons but ignores stray clicks on the backdrop).
    $__outside = $dismissable && $outsideDismissable;
@endphp

<div class="arch-modal" data-architect-dialog
     data-size="{{ $size }}"
     @if ($dismissable) data-dismissable="true" @endif
     x-data="architectDialog(@js($manageFocus), @js($modal))"
     x-id="['architect-dialog-title']"
     x-on:architect:modal:open:{{ $name }}.window="show($event)"
     x-on:architect:modal:close:{{ $name }}.window="open = false"
     x-on:architect:dialog:ancestor-close="close()"
     x-cloak>
    <div class="arch-modal__backdrop" x-show="open" @if ($__outside) @click="open = false" @endif></div>
    <div class="arch-modal__wrapper" x-show="open" @if ($__outside) @click.self="open = false" @endif>
        <{{ $modal ? 'dialog' : 'div' }} class="arch-modal__panel" {{ $attributes }} x-ref="dialog" role="{{ $role }}" tabindex="-1"
             @if ($attributes->has('aria-label') || $attributes->has('aria-labelledby'))
             @elseif (isset($title))
             :aria-labelledby="$id('architect-dialog-title')"
             @else
             aria-label="{{ __('architect::architect.dialog') }}"
             @endif
             @if ($modal)
             @cancel.prevent="{{ $dismissable && $escapeDismissable ? 'open = false' : '' }}"
             @keydown.escape.stop.prevent="{{ $dismissable && $escapeDismissable ? 'open = false' : '' }}"
             @if ($__outside) @click="backdrop($event)" @endif
             @elseif ($escapeDismissable) @keydown.escape.stop="{{ $dismissable ? 'open = false' : '' }}" @endif>
            @isset($title)
                <div class="arch-card-header" :id="$id('architect-dialog-title')">{{ $title }}</div>
            @endisset
            <div class="arch-card-body">{{ $slot }}</div>
            @isset($footer)
                <div class="arch-card-footer">{{ $footer }}</div>
            @endisset
        </{{ $modal ? 'dialog' : 'div' }}>
    </div>
</div>
