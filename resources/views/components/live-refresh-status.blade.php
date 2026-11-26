@props([
    'options' => null,
    'seconds' => 30,
    'pauseWhenHidden' => true,
    'indicator' => true,
    'method' => '$refresh',
    'args' => [],
    'name' => null,
])

{{--
    The indicator ("Updated 12 s ago" and a pause button) and the timer behind it. It refreshes the whole Livewire component
    it sits in, so put it anywhere inside that component's view. `options` takes a Support\LiveRefresh (what the builders pass);
    otherwise the props are used. With indicator=false only the timer is rendered.
--}}
@php
    $live = $options instanceof \Entelechy\Architect\Support\LiveRefresh
        ? $options
        : \Entelechy\Architect\Support\LiveRefresh::make((int) $seconds, (bool) $pauseWhenHidden, (bool) $indicator);
    $messages = [
        'justNow' => __('Updated just now'),
        'seconds' => __('Updated :count s ago'),
        'minutes' => __('Updated :count min ago'),
        'hours' => __('Updated :count h ago'),
        'paused' => __('Paused'),
        'offline' => __('Offline'),
        'retrying' => __('Update failed, retrying in :count s'),
        'refreshing' => __('Updating…'),
    ];
@endphp
<div {{ $attributes->class(['arch-live-refresh']) }}
     @unless ($live->indicator) hidden @endunless
     x-data="architectLiveRefresh({
        seconds: @js($live->seconds),
        pauseWhenHidden: @js($live->pauseWhenHidden),
        maxBackoff: @js((int) config('architect.live_refresh.max_backoff_seconds', 300)),
        method: @js($method),
        args: @js(array_values($args)),
        name: @js($name),
        messages: @js($messages),
     })"
     x-bind:data-status="status">
    @if ($live->indicator)
        <span class="arch-live-refresh__dot" aria-hidden="true"></span>
        <span class="arch-live-refresh__label" x-text="label" data-live-refresh-label></span>
        <button type="button"
                class="arch-live-refresh__toggle"
                x-on:click="toggle()"
                x-bind:aria-pressed="paused ? 'true' : 'false'"
                x-bind:aria-label="paused ? @js(__('Resume live updates')) : @js(__('Pause live updates'))">
            <i class="fas" x-bind:class="paused ? 'fa-play' : 'fa-pause'" aria-hidden="true"></i>
        </button>
    @endif
</div>
