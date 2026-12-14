@props(['name', 'label', 'placeholder' => null, 'busy' => false, 'rows' => 2, 'maxLength' => null, 'submitLabel' => null])
@php
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A prompt input requires a name of letters, digits, hyphens and underscores, starting with a letter.');
    }
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A prompt input requires a non-empty accessible label.');
    }
    if (! is_bool($busy)) {
        throw new \InvalidArgumentException('A prompt input busy option must be true or false.');
    }
    if (! is_int($rows) || $rows < 1 || $rows > 12 || ($maxLength !== null && (! is_int($maxLength) || $maxLength < 1 || $maxLength > 100000))) {
        throw new \InvalidArgumentException('A prompt input needs rows from 1 to 12 and a maxLength from 1 to 100000.');
    }
    foreach (['placeholder' => $placeholder, 'submitLabel' => $submitLabel] as $__field => $__text) {
        if ($__text !== null && ! is_string($__text)) {
            throw new \InvalidArgumentException("A prompt input {$__field} must be a string or null.");
        }
    }
    $__options = ['name' => $name];
@endphp
{{-- A message box. Enter sends and Shift+Enter adds a line (not while composing text with an input method). It dispatches
     architect:prompt:submit { name, text } and clears itself; while `busy` the send button becomes Stop and dispatches architect:prompt:stop.
     Slots: `attachments` (above the box) and `actions` (beside Send). Validate and authorise on the server. --}}
<form {{ $attributes->class(['arch-prompt-input']) }} wire:ignore x-data="{ text: '', composing: false, ...@js($__options),
        send() { const value = this.text.trim(); if (value === '' || @js($busy)) return; this.$dispatch('architect:prompt:submit', { name: this.name, text: value }); this.text = ''; this.$nextTick(() => this.fit()); },
        fit() { const area = this.$refs.area; area.style.height = 'auto'; area.style.height = Math.min(area.scrollHeight, 240) + 'px'; } }"
      x-on:submit.prevent="@if ($busy) $dispatch('architect:prompt:stop', { name }) @else send() @endif">
    @isset($attachments)<div class="arch-prompt-input__attachments">{{ $attachments }}</div>@endisset
    <textarea x-ref="area" class="arch-prompt-input__text" rows="{{ $rows }}" aria-label="{{ $label }}" @if ($placeholder !== null) placeholder="{{ $placeholder }}" @endif @if ($maxLength) maxlength="{{ $maxLength }}" @endif
              x-model="text" x-on:input="fit()" x-on:compositionstart="composing = true" x-on:compositionend="composing = false"
              x-on:keydown.enter="if (!$event.shiftKey && !composing && !$event.isComposing) { $event.preventDefault(); $root.requestSubmit(); }"></textarea>
    <div class="arch-prompt-input__bar">
        <div class="arch-prompt-input__actions">@isset($actions){{ $actions }}@endisset</div>
        <button type="submit" class="arch-button" data-variant="solid" data-color="{{ $busy ? 'secondary' : 'primary' }}" data-size="sm" @unless ($busy) x-bind:disabled="text.trim() === ''" @endunless>
            <i class="fas {{ $busy ? 'fa-stop' : 'fa-arrow-up' }}" aria-hidden="true"></i><span>{{ $busy ? __('architect::architect.prompt_stop') : ($submitLabel ?? __('architect::architect.prompt_send')) }}</span>
        </button>
    </div>
</form>
