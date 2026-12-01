@props(['vertical' => false])

@if ($vertical)
    <div {{ $attributes->class(['arch-rule-line', 'arch-rule-line--vertical']) }} role="separator" aria-orientation="vertical"></div>
@else
    <hr {{ $attributes->class(['arch-rule-line']) }}>
@endif
