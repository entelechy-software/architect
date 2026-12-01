@props(['gap' => 'md'])
@php
    $gap = \Entelechy\Architect\Support\Style\LayoutOptions::choice('gap', $gap, ['none', 'xs', 'sm', 'md', 'lg', 'xl']);
@endphp
<div {{ $attributes->class(['arch-page-frame'])->merge(['data-gap' => $gap]) }}>
    @isset($header)<header class="arch-page-frame__header">{{ $header }}</header>@endisset
    <div class="arch-page-frame__body">
        @isset($aside)<aside class="arch-page-frame__aside">{{ $aside }}</aside>@endisset
        <div class="arch-page-frame__content">{{ $slot }}</div>
    </div>
    @isset($footer)<footer class="arch-page-frame__footer">{{ $footer }}</footer>@endisset
</div>
