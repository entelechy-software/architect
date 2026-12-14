@props(['from' => 'assistant', 'label' => null, 'time' => null, 'streaming' => false, 'streamUrl' => null])
@php
    $from = \Entelechy\Architect\Support\Style\LayoutOptions::choice('from', $from, ['user', 'assistant', 'system']);
    foreach (['label' => $label, 'time' => $time] as $__name => $__text) {
        if ($__text !== null && (! is_string($__text) || trim($__text) === '')) {
            throw new \InvalidArgumentException("A message {$__name} must be a non-empty string or null.");
        }
    }
    if (! is_bool($streaming)) {
        throw new \InvalidArgumentException('A message streaming option must be true or false.');
    }
    if ($streamUrl !== null && (! is_string($streamUrl) || ! \Entelechy\Architect\Elemental\SafeUrl::allows($streamUrl) || preg_match('#^(mailto|tel):#i', $streamUrl) === 1)) {
        throw new \InvalidArgumentException('A message stream URL must be a relative or http(s) URL.');
    }
    $__name = $label ?? __('architect::architect.message_from_'.$from);
    $__streamsFrom = $streamUrl !== null;
    $streaming = $streaming || $__streamsFrom;
@endphp
{{-- data-arch-message is the hook the message scroller uses to anchor, count and jump between turns. With `stream-url` the text is read from a Server-Sent
     Events endpoint (see Support\Stream\StreamResponse) and appended as plain text after the slot; the endpoint must authorise the request. --}}
<article {{ $attributes->class(['arch-message']) }} data-arch-message data-from="{{ $from }}" aria-label="{{ $__name }}" @if ($streaming) aria-busy="true" data-streaming="true" @endif
         @if ($__streamsFrom) wire:ignore x-data="architectMessageStream(@js(['url' => $streamUrl, 'labels' => ['finished' => __('architect::architect.stream_finished'), 'stopped' => __('architect::architect.stream_stopped'), 'failed' => __('architect::architect.stream_failed'), 'interrupted' => __('architect::architect.stream_interrupted'), 'unreachable' => __('architect::architect.stream_unreachable')]]))" @endif>
    @isset($avatar)<div class="arch-message__avatar">{{ $avatar }}</div>@endisset
    <div class="arch-message__main">
        @if ($label !== null || $time !== null)
            <div class="arch-message__meta">
                @if ($label !== null)<span class="arch-message__author">{{ $label }}</span>@endif
                @if ($time !== null)<span class="arch-message__time">{{ $time }}</span>@endif
            </div>
        @endif
        <div class="arch-message__body">{{ $slot }}@if ($__streamsFrom)<span x-ref="stream" class="arch-message__stream"></span>@endif</div>
        @if ($__streamsFrom)
            <div class="arch-message__actions"><button type="button" class="arch-code-block__action" x-show="status === 'running'" x-cloak x-on:click="stop()">{{ __('architect::architect.stream_stop') }}</button></div>
            <span class="arch-sr-only" role="status" x-text="announcement"></span>
        @endif
        @isset($actions)<div class="arch-message__actions">{{ $actions }}</div>@endisset
    </div>
</article>
