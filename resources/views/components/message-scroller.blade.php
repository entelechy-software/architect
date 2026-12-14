@props(['label', 'height' => '28rem', 'threshold' => 48, 'start' => 'latest'])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A message scroller requires a non-empty accessible label.');
    }
    $start = \Entelechy\Architect\Support\Style\LayoutOptions::choice('start', $start, ['latest', 'last-user']);
    if (! is_string($height) || preg_match('/^\d{1,4}(?:\.\d{1,3})?(?:px|rem|em|vh|dvh|%)$/D', $height) !== 1) {
        throw new \InvalidArgumentException('A message scroller height must be a CSS length such as 28rem.');
    }
    if (! is_int($threshold) || $threshold < 0 || $threshold > 500) {
        throw new \InvalidArgumentException('A message scroller threshold must be an integer from 0 to 500 pixels.');
    }
    $__options = [
        'threshold' => $threshold,
        'start' => $start,
        'newMessages' => __('architect::architect.message_scroller_new_messages'),
        'newMessage' => __('architect::architect.message_scroller_new_message'),
    ];
@endphp
{{-- Dispatches architect:message-scroller:near-top when the reader reaches the oldest loaded message, so the host can load more. --}}
<div {{ $attributes->class(['arch-message-scroller']) }} style="--arch-message-scroller-height: {{ $height }}" x-data="architectMessageScroller(@js($__options))">
    <div class="arch-message-scroller__viewport" x-ref="viewport" role="log" aria-live="off" aria-label="{{ $label }}" tabindex="0"
         x-on:scroll.passive="onScroll()">
        <div class="arch-message-scroller__content" x-ref="content">{{ $slot }}</div>
    </div>
    <button type="button" class="arch-button arch-message-scroller__jump" data-variant="outline" data-color="primary" x-cloak x-show="!atLatest" x-on:click="jumpToLatest()">
        {{ __('architect::architect.message_scroller_jump') }}
        <span class="arch-badge" data-color="primary" x-show="unread > 0" x-text="unread"></span>
    </button>
    <span class="arch-sr-only" role="status" aria-live="polite" x-text="announcement"></span>
</div>
