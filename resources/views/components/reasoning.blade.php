@props(['streaming' => false, 'duration' => null, 'open' => null])
@php
    if (! is_bool($streaming)) {
        throw new \InvalidArgumentException('A reasoning streaming option must be true or false.');
    }
    if ($duration !== null && (! is_int($duration) || $duration < 0)) {
        throw new \InvalidArgumentException('A reasoning duration is a number of seconds or null.');
    }
    if ($open !== null && ! is_bool($open)) {
        throw new \InvalidArgumentException('A reasoning open option must be true, false or null.');
    }
    $__summary = $streaming ? __('architect::architect.reasoning_thinking') : ($duration !== null ? __('architect::architect.reasoning_duration', ['seconds' => $duration]) : __('architect::architect.reasoning_label'));
@endphp
{{-- The assistant's thinking: open while it streams (unless `open` says otherwise), collapsed once done. Show only what the host is willing to expose. --}}
<details {{ $attributes->class(['arch-reasoning']) }} @if ($open ?? $streaming) open @endif @if ($streaming) aria-busy="true" data-streaming="true" @endif>
    <summary class="arch-reasoning__summary"><i class="fas {{ $streaming ? 'fa-spinner' : 'fa-brain' }} arch-reasoning__icon" aria-hidden="true"></i><span>{{ $__summary }}</span></summary>
    <div class="arch-reasoning__body">{{ $slot }}</div>
</details>
