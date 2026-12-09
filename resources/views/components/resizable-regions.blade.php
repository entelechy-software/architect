@props(['name', 'label', 'panes', 'orientation' => 'horizontal', 'persist' => false])
@php
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1
        || ! is_string($label) || trim($label) === ''
        || ! in_array($orientation, ['horizontal', 'vertical'], true) || ! is_bool($persist)
        || ! is_array($panes) || ! array_is_list($panes) || count($panes) < 2) {
        throw new \InvalidArgumentException('Resizable regions require a valid name, label, orientation and at least two panes.');
    }
    $__paneSlots = get_defined_vars();
    $__keys = [];
    $__sizes = 0;
    foreach ($panes as &$__pane) {
        if (! is_array($__pane) || array_diff(array_keys($__pane), ['key', 'label', 'size', 'min', 'max', 'collapsible']) !== []
            || ! isset($__pane['key'], $__pane['label'], $__pane['size'])
            || ! is_string($__pane['key']) || preg_match('/^[a-z][a-zA-Z0-9]*$/', $__pane['key']) !== 1
            || in_array($__pane['key'], $__keys, true)
            || ! isset($__paneSlots[$__pane['key']]) || ! $__paneSlots[$__pane['key']] instanceof \Illuminate\View\ComponentSlot
            || ! is_string($__pane['label']) || trim($__pane['label']) === '') {
            throw new \InvalidArgumentException('Each resizable pane requires a unique key, matching named slot and label.');
        }
        $__pane += ['min' => 10, 'max' => 100, 'collapsible' => false];
        if (! is_int($__pane['size']) || ! is_int($__pane['min']) || ! is_int($__pane['max'])
            || $__pane['min'] < 1 || $__pane['max'] > 100 || $__pane['min'] > $__pane['size']
            || $__pane['size'] > $__pane['max'] || ! is_bool($__pane['collapsible'])) {
            throw new \InvalidArgumentException('Resizable pane percentages must satisfy 1 <= min <= size <= max <= 100.');
        }
        $__sizes += $__pane['size'];
        $__keys[] = $__pane['key'];
    }
    unset($__pane);
    if ($__sizes !== 100) {
        throw new \InvalidArgumentException('Resizable pane sizes must total 100 percent.');
    }
    $__messages = [
        'storage' => __('architect::architect.regions_storage_error'),
        'invalid' => __('architect::architect.regions_saved_invalid'),
        'resize' => __('architect::architect.regions_resize_error'),
    ];
@endphp
<div {{ $attributes->class(['arch-resizable-regions']) }} data-orientation="{{ $orientation }}"
     x-data="architectResizableRegions(@js(['name' => $name, 'panes' => $panes, 'orientation' => $orientation, 'persist' => $persist, 'messages' => $__messages]))">
    <div class="arch-resizable-regions__controls" x-cloak x-show="ready">
        <button type="button" class="arch-button" data-variant="outline" data-color="primary" x-on:click="reset()">{{ __('architect::architect.regions_reset') }}</button>
        @foreach ($panes as $index => $pane)
            @if ($pane['collapsible'])
                <button type="button" class="arch-button" data-variant="outline" data-color="primary"
                        x-on:click="toggle({{ $index }})" x-bind:aria-expanded="sizes[{{ $index }}] > 0"
                        aria-controls="arch-region-{{ $name }}-{{ $pane['key'] }}"
                        x-text="sizes[{{ $index }}] === 0 ? @js(__('architect::architect.regions_expand', ['label' => $pane['label']])) : @js(__('architect::architect.regions_collapse', ['label' => $pane['label']]))"></button>
            @endif
        @endforeach
    </div>
    <p class="arch-resizable-regions__error" role="status" aria-live="polite" x-cloak x-show="error" x-text="error"></p>
    <div class="arch-resizable-regions__track" x-ref="track" role="group" aria-label="{{ $label }}">
        @foreach ($panes as $index => $pane)
            <section class="arch-resizable-regions__pane" id="arch-region-{{ $name }}-{{ $pane['key'] }}" aria-label="{{ $pane['label'] }}"
                     style="flex-grow: {{ $pane['size'] }}" x-bind:style="{ flexGrow: sizes[{{ $index }}] }"
                     x-bind:hidden="sizes[{{ $index }}] === 0">{{ $__paneSlots[$pane['key']] }}</section>
            @if (! $loop->last)
                <div class="arch-resizable-regions__divider" x-cloak x-show="ready" role="separator" tabindex="0"
                     aria-label="{{ __('architect::architect.regions_divider', ['label' => $pane['label']]) }}"
                     aria-controls="arch-region-{{ $name }}-{{ $pane['key'] }}"
                     aria-orientation="{{ $orientation === 'horizontal' ? 'vertical' : 'horizontal' }}"
                     x-bind:aria-valuemin="limits({{ $index }}).min" x-bind:aria-valuemax="limits({{ $index }}).max"
                     x-bind:aria-valuenow="sizes[{{ $index }}]"
                     x-on:keydown="key($event, {{ $index }})"
                     x-on:pointerdown="startDrag($event, {{ $index }})"
                     x-on:pointermove="drag($event)" x-on:pointerup="endDrag($event)" x-on:pointercancel="endDrag($event)"></div>
            @endif
        @endforeach
    </div>
</div>
