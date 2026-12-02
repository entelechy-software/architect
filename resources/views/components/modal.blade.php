@props([
    'name' => '',
    'size' => 'md',
    'dismissable' => true,
    'manageFocus' => false,
    'escapeDismissable' => false,
])

<div class="arch-modal"
     data-size="{{ $size }}"
     @if ($dismissable) data-dismissable="true" @endif
     x-data="architectDialog(@js($manageFocus))"
     x-id="['architect-dialog-title']"
     x-on:architect:modal:open:{{ $name }}.window="show()"
     x-on:architect:modal:close:{{ $name }}.window="open = false"
     x-cloak>
    <div class="arch-modal__backdrop" x-show="open" @if ($dismissable) @click="open = false" @endif></div>
    <div class="arch-modal__wrapper" x-show="open" @if ($dismissable) @click.self="open = false" @endif>
        <div class="arch-modal__panel" {{ $attributes }} x-ref="dialog" role="dialog" tabindex="-1"
             @if ($attributes->has('aria-label') || $attributes->has('aria-labelledby'))
             @elseif (isset($title))
             :aria-labelledby="$id('architect-dialog-title')"
             @else
             aria-label="{{ __('architect::architect.dialog') }}"
             @endif
             @if ($escapeDismissable) @keydown.escape.stop="{{ $dismissable ? 'open = false' : '' }}" @endif>
            @isset($title)
                <div class="arch-card-header" :id="$id('architect-dialog-title')">{{ $title }}</div>
            @endisset
            <div class="arch-card-body">{{ $slot }}</div>
            @isset($footer)
                <div class="arch-card-footer">{{ $footer }}</div>
            @endisset
        </div>
    </div>
</div>
