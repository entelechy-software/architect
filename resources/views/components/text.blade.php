{{-- Props are resolved by \Entelechy\Architect\View\Components\Text --}}
<{{ $element }}
    {{ $attributes->merge(['class' => 'arch-text']) }}
    @if ($size) data-size="{{ $size }}" @endif
    @if ($weight) data-weight="{{ $weight }}" @endif
    @if ($leading) data-leading="{{ $leading }}" @endif
    @if ($color) data-color="{{ $color }}" @endif
    @if ($align) data-align="{{ $align }}" @endif
    @if ($transform) data-transform="{{ $transform }}" @endif
    @if ($truncate) data-truncate="true" @endif
    @if ($mono) data-mono="true" @endif
    @if ($italic) data-italic="true" @endif>{{ $slot }}</{{ $element }}>
