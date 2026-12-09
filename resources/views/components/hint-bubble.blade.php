@props(['name', 'label', 'description', 'placement' => 'top'])
@php
    \Entelechy\Architect\Elemental\Popover::make($name)->placement($placement);
    if (! is_string($label) || trim($label) === '' || ! is_string($description) || trim($description) === '') {
        throw new \InvalidArgumentException('A hint bubble requires a non-empty label and description.');
    }
    $id = 'arch-hint-'.$name;
@endphp
<span {{ $attributes->class(['arch-popover', 'arch-hint-bubble']) }}
      x-data="architectPopover({ id: @js($id), name: @js($name), placement: @js($placement), openOn: 'hover', tooltip: true })"
      x-on:architect:popover:opened.window="onOtherOpened($event)">
    <button type="button" class="arch-popover__trigger" data-trigger="text" x-ref="trigger" aria-describedby="{{ $id }}">{{ $label }}</button>
    <span id="{{ $id }}" class="arch-popover__panel" popover="manual" role="tooltip" x-ref="panel" style="width:max-content;max-width:min(320px, calc(100vw - 1rem))">
        <span class="arch-popover__body">{{ $description }}</span>
    </span>
</span>
