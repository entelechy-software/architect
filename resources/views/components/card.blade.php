@props([
    'padding' => true,
])

{{-- `shadow` is a style helper prop (see StyleProps): shadow="lg", or :shadow="false" for none. --}}
<div {{ $attributes->merge(['class' => 'arch-card']) }}>
    @isset($header)
        <div class="arch-card-header">{{ $header }}</div>
    @endisset

    <div class="arch-card-body" @if (! $padding) style="padding: 0" @endif>
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="arch-card-footer">{{ $footer }}</div>
    @endisset
</div>
