@props([
    'name', 'label', 'title', 'message', 'confirmLabel',
    'placement' => 'bottom', 'action' => null, 'pending' => false, 'error' => null,
])
@php
    \Entelechy\Architect\Elemental\Popover::make($name)->placement($placement);
    foreach ([$label, $title, $message, $confirmLabel] as $text) {
        if (! is_string($text) || trim($text) === '') {
            throw new \InvalidArgumentException('A decision bubble requires non-empty labels, title and message.');
        }
    }
    if ($action !== null && (! is_string($action) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $action) !== 1)) {
        throw new \InvalidArgumentException('A decision bubble action must be a Livewire method name.');
    }
    if ($error !== null && ! is_string($error)) {
        throw new \InvalidArgumentException('A decision bubble error must be a string or null.');
    }
    $id = 'arch-decision-'.$name;
@endphp
<span {{ $attributes->class(['arch-popover', 'arch-decision-bubble']) }}
      data-pending="{{ $pending ? 'true' : 'false' }}"
      x-data="architectPopover({ id: @js($id), name: @js($name), placement: @js($placement), dismissOutside: false, dismissEscape: false })"
      x-on:architect:popover:close:{{ $name }}.window="hide(true)"
      x-on:architect:popover:opened.window="if ($root.dataset.pending !== 'true' && !$root.querySelector('[data-decision-confirm]').disabled) onOtherOpened($event)">
    <button type="button" class="arch-button arch-popover__trigger" data-variant="outline" data-color="primary"
            x-ref="trigger" @disabled($pending)
            @if ($action !== null) wire:loading.attr="disabled" wire:target="{{ $action }}" @endif>{{ $label }}</button>
    <span id="{{ $id }}" class="arch-popover__panel" popover="manual" role="dialog" tabindex="-1"
          aria-labelledby="{{ $id }}-title" x-ref="panel" wire:ignore.self
          x-on:keydown.escape.stop="if ($root.dataset.pending !== 'true' && !$root.querySelector('[data-decision-confirm]').disabled) hide(true)"
          style="width:max-content;max-width:min(320px, calc(100vw - 1rem))">
        <span class="arch-popover__header"><span class="arch-popover__title" id="{{ $id }}-title">{{ $title }}</span></span>
        <span class="arch-popover__body">
            <span class="arch-decision-bubble__message">{{ $message }}</span>
            @if ($error !== null && $error !== '')<span class="arch-decision-bubble__error" role="alert">{{ $error }}</span>@endif
            @if ($pending)<span class="arch-decision-bubble__status" role="status">{{ __('architect::architect.loading') }}</span>@endif
            @if ($action !== null)<span class="arch-decision-bubble__status" role="status" wire:loading wire:target="{{ $action }}">{{ __('architect::architect.loading') }}</span>@endif
            <span class="arch-decision-bubble__actions">
                <button type="button" class="arch-button" data-variant="outline" data-color="secondary" x-on:click="hide(true)"
                        @disabled($pending) @if ($action !== null) wire:loading.attr="disabled" wire:target="{{ $action }}" @endif>{{ __('architect::architect.cancel_button') }}</button>
                <button type="button" class="arch-button" data-variant="solid" data-color="primary" data-decision-confirm
                        x-on:click="$dispatch('architect:decision:confirm', { name: @js($name) })"
                        @disabled($pending) @if ($action !== null) wire:click="{{ $action }}" wire:loading.attr="disabled" wire:target="{{ $action }}" @endif>{{ $confirmLabel }}</button>
            </span>
        </span>
    </span>
</span>
