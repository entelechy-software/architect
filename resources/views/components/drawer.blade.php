@props(['name', 'title', 'direction' => 'bottom', 'snaps' => [1], 'initial' => null, 'dismissable' => true, 'handle' => true, 'size' => null])
@php
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A drawer requires a name of letters, digits, hyphens and underscores, starting with a letter.');
    }
    if (! is_string($title) || trim($title) === '') {
        throw new \InvalidArgumentException('A drawer requires a non-empty title.');
    }
    $direction = \Entelechy\Architect\Support\Style\LayoutOptions::choice('direction', $direction, ['bottom', 'top', 'start', 'end']);
    // Fractions of the panel that show, smallest first, ending with fully open.
    if (! is_array($snaps) || ! array_is_list($snaps) || $snaps === [] || count($snaps) > 6) {
        throw new \InvalidArgumentException('Drawer snaps must be a list of one to six fractions.');
    }
    $__previous = 0;
    foreach ($snaps as $__snap) {
        if ((! is_int($__snap) && ! is_float($__snap)) || $__snap <= $__previous || $__snap > 1) {
            throw new \InvalidArgumentException('Drawer snaps must increase, each above 0 and at most 1.');
        }
        $__previous = $__snap;
    }
    if ($__previous !== 1 && $__previous !== 1.0) {
        throw new \InvalidArgumentException('The last drawer snap must be 1 (fully open).');
    }
    if ($initial !== null && (! is_int($initial) || $initial < 0 || $initial >= count($snaps))) {
        throw new \InvalidArgumentException('The initial drawer snap must be an index into the snaps.');
    }
    foreach (['dismissable' => $dismissable, 'handle' => $handle] as $__option => $__flag) {
        if (! is_bool($__flag)) {
            throw new \InvalidArgumentException("A drawer {$__option} option must be true or false.");
        }
    }
    if ($size !== null && (! is_string($size) || preg_match('/^\d{1,4}(?:\.\d{1,3})?(?:px|rem|em|vh|dvh|vw|%)$/D', $size) !== 1)) {
        throw new \InvalidArgumentException('A drawer size must be a CSS length such as 60dvh.');
    }
    $__vertical = in_array($direction, ['bottom', 'top'], true);
    $__options = ['direction' => $direction, 'snaps' => array_map('floatval', $snaps), 'initial' => $initial, 'dismissible' => $dismissable, 'name' => $name];
@endphp
{{-- Open with $dispatch('architect:drawer:open:NAME'). A native modal dialog: focus is contained and returns to the trigger. Dragging starts
     from the header and grip only, so content still scrolls. Every gesture has an alternative: the grip is a slider with arrow/Home/End keys
     when there is more than one snap, the Close button and Escape close it, and clicking outside closes it unless dismissable is false. --}}
<div data-architect-dialog x-data="architectDrawer(@js($__options))" x-id="['architect-dialog-title']"
     x-on:architect:drawer:open:{{ $name }}.window="show($event)"
     x-on:architect:drawer:close:{{ $name }}.window="open = false"
     x-on:architect:dialog:ancestor-close="close()" x-cloak>
    <dialog {{ $attributes->class(['arch-drawer']) }} data-direction="{{ $direction }}" x-ref="dialog" role="dialog" tabindex="-1"
            :aria-labelledby="$id('architect-dialog-title')" @if ($size !== null) style="--arch-drawer-size: {{ $size }}" @endif
            @cancel.prevent="{{ $dismissable ? 'open = false' : '' }}" @keydown.escape.stop.prevent="{{ $dismissable ? 'open = false' : '' }}"
            @if ($dismissable) @click="backdrop($event)" @endif>
        <div class="arch-drawer__top" x-bind:data-dragging="dragging ? 'true' : null"
             x-on:pointerdown="startDrag($event)" x-on:pointermove="moveDrag($event)" x-on:pointerup="endDrag($event)" x-on:pointercancel="endDrag($event)">
            @if ($handle && $__vertical)
                @if (count($snaps) > 1)
                    <div class="arch-drawer__grip" role="slider" tabindex="0" aria-label="{{ __('architect::architect.drawer_size') }}" aria-orientation="vertical"
                         aria-valuemin="0" aria-valuemax="{{ count($snaps) - 1 }}" x-bind:aria-valuenow="snapIndex" x-bind:aria-valuetext="valueText()"
                         x-on:keydown="handleKey($event)"></div>
                @else
                    <div class="arch-drawer__grip" aria-hidden="true"></div>
                @endif
            @endif
            <div class="arch-drawer__header">
                <span class="arch-drawer__title" :id="$id('architect-dialog-title')">{{ $title }}</span>
                <button type="button" class="arch-drawer__close" x-on:click="open = false" aria-label="{{ __('architect::architect.drawer_close') }}"><i class="fas fa-xmark" aria-hidden="true"></i></button>
            </div>
        </div>
        <div class="arch-drawer__body">{{ $slot }}</div>
        @isset($footer)<div class="arch-drawer__footer">{{ $footer }}</div>@endisset
    </dialog>
</div>
