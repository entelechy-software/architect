@props([
    'padding' => true,
])

@php
    // `padding` is the card's own prop: false removes the body padding, a spacing token (xs..xl) sets it.
    $bodyPadding = is_string($padding) ? \Entelechy\Architect\Support\Style\StyleProps::token('padding', $padding) : null;
@endphp
{{-- `shadow` is a style helper prop (see StyleProps): shadow="lg", or :shadow="false" for none. --}}
<div {{ $attributes->merge(['class' => 'arch-card']) }}>
    @isset($header)
        <div class="arch-card-header">{{ $header }}</div>
    @endisset

    <div class="arch-card-body" @if ($padding === false || $padding === 'false' || $padding === 'none') style="padding: 0" @elseif ($bodyPadding !== null) data-arch-p="{{ $bodyPadding }}" @endif>
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="arch-card-footer">{{ $footer }}</div>
    @endisset
</div>
