@props([
    'name' => '',
    'width' => 'md',
    'position' => 'right',
    'dismissable' => true,
    'manageFocus' => false,
    'escapeDismissable' => false,
    'modal' => false,
])

<div data-architect-dialog x-data="architectDialog(@js($manageFocus), @js($modal))"
     x-id="['architect-dialog-title']"
     x-on:architect:slide-over:open:{{ $name }}.window="show($event)"
     x-on:architect:slide-over:close:{{ $name }}.window="open = false"
     x-on:architect:dialog:ancestor-close="close()"
     x-cloak>
    <div class="arch-slide-over-backdrop" x-show="open" @if ($dismissable) @click="open = false" @endif></div>
    <{{ $modal ? 'dialog' : 'div' }} class="arch-slide-over"
         data-width="{{ $width }}"
         data-position="{{ $position }}"
         @if (! $modal) x-show="open"
         x-transition:enter="transition ease-out duration-200"
         x-transition:leave="transition ease-in duration-150" @endif
         {{ $attributes }} x-ref="dialog" role="dialog" tabindex="-1"
         @if ($attributes->has('aria-label') || $attributes->has('aria-labelledby'))
         @elseif (isset($title))
         :aria-labelledby="$id('architect-dialog-title')"
         @else
         aria-label="{{ __('architect::architect.dialog') }}"
         @endif
         @if ($modal)
         @cancel.prevent="{{ $dismissable && $escapeDismissable ? 'open = false' : '' }}"
         @keydown.escape.stop.prevent="{{ $dismissable && $escapeDismissable ? 'open = false' : '' }}"
         @if ($dismissable) @click="backdrop($event)" @endif
         @elseif ($escapeDismissable) @keydown.escape.stop="{{ $dismissable ? 'open = false' : '' }}" @endif>
        <div class="arch-slide-over-header">
            <span class="arch-slide-over-title" :id="$id('architect-dialog-title')">{{ $title ?? '' }}</span>
        </div>
        <div class="arch-slide-over-body">{{ $slot }}</div>
        @isset($footer)
            <div class="arch-slide-over-footer">{{ $footer }}</div>
        @endisset
    </{{ $modal ? 'dialog' : 'div' }}>
</div>
