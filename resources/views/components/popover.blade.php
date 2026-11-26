@props([
    'name',
    'placement' => 'bottom',
    'title' => null,
    'triggerType' => 'button',
    'label' => null,
    'icon' => null,
    'openOn' => 'click',
    'dismissOutside' => true,
    'dismissEscape' => true,
    'closeButton' => false,
    'arrow' => true,
    'offset' => 8,
    'width' => 320,
])

@php
    // `trigger-type` picks the built-in trigger ('button' | 'icon' | 'text'); the `trigger` slot replaces it.
    $popoverModel = \Entelechy\Architect\Elemental\Popover::make($name)
        ->trigger($triggerType, $label, $icon)
        ->placement($placement)
        ->openOn($openOn)
        ->dismissOnClickOutside((bool) $dismissOutside)
        ->dismissOnEscape((bool) $dismissEscape)
        ->closeButton((bool) $closeButton)
        ->arrow((bool) $arrow)
        ->offset((int) $offset)
        ->width((int) $width);

    if ($title !== null) {
        $popoverModel = $popoverModel->title($title);
    }
@endphp

@include('architect::elemental.popover', [
    'popover' => $popoverModel,
    'triggerSlot' => $trigger ?? null,
    'bodySlot' => $slot,
])
