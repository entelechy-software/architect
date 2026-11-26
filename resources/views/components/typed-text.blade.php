{{-- wire:ignore: a Livewire re-render must not reset what Alpine has typed or the data-ready marker the script sets. Props are resolved by \Entelechy\Architect\View\Components\TypedText. The first string is plain server-rendered text: it is what shows without JavaScript, with reduced motion, or with animations switched off. --}}
@php
    $isAnimated = $animated();
@endphp
<{{ $element }} {{ $attributes->merge(['class' => 'arch-typed-text']) }}
    @if ($isAnimated)
        x-data="architectTypedText(@js($options))"
        data-armed
        wire:ignore
        @if ($reserve) data-reserve @endif
        @if (! $cursor) data-no-cursor @endif
    @endif>
    @if ($isAnimated && $reserve)<span class="arch-typed-text__sizer" aria-hidden="true">{{ $longest() }}@if ($cursor)<span class="arch-typed-text__cursor"></span>@endif</span>@endif
    <span class="arch-typed-text__text" @if ($isAnimated) aria-hidden="true" @endif><span @if ($isAnimated) x-text="shown" @endif>{{ $items[0] ?? '' }}</span>@if ($isAnimated && $cursor)<span class="arch-typed-text__cursor" aria-hidden="true"></span>@endif</span>
    @if ($isAnimated)<span class="arch-sr-only">{{ implode(' ', $items) }}</span>@endif
</{{ $element }}>
