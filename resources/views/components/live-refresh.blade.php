@props([
    'seconds' => 30,
    'pauseWhenHidden' => true,
    'indicator' => true,
    'method' => '$refresh',
    'args' => [],
    'name' => null,
])

{{--
    Keeps the Livewire component this sits in fresh: it re-reads its data every `seconds`, but only while the page is
    visible and online, backs off when requests fail, and shows how old the data is.

    <x-architect::live-refresh :seconds="15">
        ...content that is rendered from the component's data...
    </x-architect::live-refresh>

    Use `method` to call one of the component's own methods instead of a plain re-render.
--}}
<div class="arch-live-refresh-wrap">
    <x-architect::live-refresh-status
        :seconds="$seconds"
        :pause-when-hidden="$pauseWhenHidden"
        :indicator="$indicator"
        :method="$method"
        :args="$args"
        :name="$name" />
    <div {{ $attributes }}>{{ $slot }}</div>
</div>
