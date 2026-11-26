@php
    /**
     * Markup shared by Elemental\Popover and <x-architect::popover>.
     *
     * @var \Entelechy\Architect\Elemental\Popover $popover
     * @var \Illuminate\Contracts\Support\Htmlable|null $triggerSlot  Custom trigger (replaces the built-in button).
     * @var \Illuminate\Contracts\Support\Htmlable|null $bodySlot     Panel body (replaces the popover's content).
     */
    $id = $popover->getId();
    $name = $popover->getName();
    $custom = isset($triggerSlot) && trim((string) $triggerSlot) !== '';
    $body = isset($bodySlot) && trim((string) $bodySlot) !== '' ? $bodySlot : $popover->getContentHtml();
@endphp
<span class="arch-popover"
      wire:ignore
      x-data="architectPopover({
          id: @js($id),
          name: @js($name),
          placement: @js($popover->getPlacement()),
          openOn: @js($popover->getOpenOn()),
          dismissOutside: @js($popover->dismissesOnClickOutside()),
          dismissEscape: @js($popover->dismissesOnEscape()),
          offset: @js($popover->getOffset()),
      })"
      x-on:architect:popover:open:{{ $name }}.window="show(true)"
      x-on:architect:popover:close:{{ $name }}.window="hide()"
      x-on:architect:popover:toggle:{{ $name }}.window="toggle()"
      x-on:architect:popover:opened.window="onOtherOpened($event)">
    @if ($custom)
        <span class="arch-popover__trigger-slot" x-ref="trigger">{{ $triggerSlot }}</span>
    @elseif ($popover->getTriggerType() === 'icon')
        {{-- Icon and text triggers are role="button" spans, not <button>s, and say aria-disabled="false" explicitly, so a surrounding disabled <fieldset> (a disabled or computed form field) neither blocks them nor marks them disabled for assistive technology. --}}
        <span class="arch-popover__trigger" data-trigger="icon" role="button" tabindex="0" aria-disabled="false" data-keep-focusable x-ref="trigger" aria-label="{{ $popover->getTriggerLabel() }}">
            <i class="{{ $popover->getTriggerIcon() }}" aria-hidden="true"></i>
        </span>
    @elseif ($popover->getTriggerType() === 'text')
        <span class="arch-popover__trigger" data-trigger="text" role="button" tabindex="0" aria-disabled="false" data-keep-focusable x-ref="trigger">{{ $popover->getTriggerLabel() }}</span>
    @else
        <button type="button" class="arch-button arch-popover__trigger" data-trigger="button" data-variant="outline" data-color="primary" data-size="sm" x-ref="trigger">{{ $popover->getTriggerLabel() }}</button>
    @endif

    <span id="{{ $id }}"
         class="arch-popover__panel"
         popover="manual"
         role="dialog"
         tabindex="-1"
         x-ref="panel"
         data-placement="{{ $popover->getPlacement() }}"
         @if ($popover->getTitle() !== null) aria-labelledby="{{ $id }}-title" @else aria-label="{{ $popover->getTriggerLabel() }}" @endif
         style="width:max-content;max-width:min({{ $popover->getWidth() }}px, calc(100vw - 1rem))">
        @if ($popover->hasArrow())
            <span class="arch-popover__arrow" aria-hidden="true"></span>
        @endif
        @if ($popover->getTitle() !== null || $popover->hasCloseButton())
            <span class="arch-popover__header">
                @if ($popover->getTitle() !== null)
                    <span class="arch-popover__title" id="{{ $id }}-title">{{ $popover->getTitle() }}</span>
                @endif
                @if ($popover->hasCloseButton())
                    <button type="button" class="arch-popover__close" aria-label="{{ __('Close') }}" x-on:click="hide(true)">&times;</button>
                @endif
            </span>
        @endif
        <span class="arch-popover__body">{{ $body }}</span>
    </span>
</span>
