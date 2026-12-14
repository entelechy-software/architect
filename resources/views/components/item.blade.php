@props(['title', 'description' => null, 'variant' => 'default', 'size' => 'md', 'href' => null])
@php
    if (! is_string($title) || trim($title) === '') {
        throw new \InvalidArgumentException('An item requires a non-empty title.');
    }
    if ($description !== null && ! is_string($description)) {
        throw new \InvalidArgumentException('An item description must be a string or null.');
    }
    $variant = \Entelechy\Architect\Support\Style\LayoutOptions::choice('variant', $variant, ['default', 'outline', 'muted']);
    $size = \Entelechy\Architect\Support\Style\LayoutOptions::choice('size', $size, ['sm', 'md']);
    if ($href !== null && ! \Entelechy\Architect\Elemental\SafeUrl::allows($href)) {
        throw new \InvalidArgumentException('An item link must be a relative, http(s), mailto or tel URL.');
    }
@endphp
{{-- The title is the link: its pseudo-element stretches over the item, while the actions stay above it and clickable. --}}
<div {{ $attributes->class(['arch-item']) }} data-variant="{{ $variant }}" data-size="{{ $size }}">
    @isset($media)<div class="arch-item__media">{{ $media }}</div>@endisset
    <div class="arch-item__content">
        <div class="arch-item__title">@if ($href !== null)<a class="arch-item__link" href="{{ $href }}">{{ $title }}</a>@else{{ $title }}@endif</div>
        @if ($description !== null && $description !== '')<div class="arch-item__description">{{ $description }}</div>@endif
        @if (trim((string) $slot) !== '')<div class="arch-item__body">{{ $slot }}</div>@endif
    </div>
    @isset($actions)<div class="arch-item__actions">{{ $actions }}</div>@endisset
</div>
