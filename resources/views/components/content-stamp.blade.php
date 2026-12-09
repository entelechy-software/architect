@props(['name', 'text' => null, 'image' => null, 'color' => 'primary', 'opacity' => 15, 'spacing' => 200, 'direction' => 'ascending'])
@php
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A content stamp name must start with a letter and contain only letters, numbers, underscores or hyphens.');
    }
    if (($text === null) === ($image === null)) {
        throw new \InvalidArgumentException('A content stamp requires exactly one of text or image.');
    }
    if ($text !== null && (! is_string($text) || trim($text) === '' || mb_strlen($text) > 80)) {
        throw new \InvalidArgumentException('Content stamp text must be non-empty and at most 80 characters.');
    }
    if ($image !== null && (! is_string($image) || preg_match('/^(?:https:\/\/[^\/\s]+\/|\/(?!\/))[^\s\x00-\x1f]*$/i', $image) !== 1)) {
        throw new \InvalidArgumentException('Content stamp image must be an HTTPS or root-relative URL.');
    }
    $color = \Entelechy\Architect\Support\Style\LayoutOptions::choice('color', $color, ['primary', 'text', 'success', 'warning', 'danger', 'info']);
    $direction = \Entelechy\Architect\Support\Style\LayoutOptions::choice('direction', $direction, ['ascending', 'descending', 'horizontal']);
    if (! is_int($opacity) || $opacity < 5 || $opacity > 50 || ! is_int($spacing) || $spacing < 80 || $spacing > 512) {
        throw new \InvalidArgumentException('Content stamp opacity must be 5–50 percent and spacing must be 80–512 pixels.');
    }
    $angle = match ($direction) { 'ascending' => -25, 'descending' => 25, default => 0 };
    $id = 'arch-content-stamp-'.$name;
@endphp
<div {{ $attributes->class(['arch-content-stamp'])->merge(['data-color' => $color]) }} @if ($image !== null) x-data="{ failed: false }" @endif>
    {{ $slot }}
    <svg class="arch-content-stamp__overlay" aria-hidden="true" focusable="false" width="100%" height="100%">
        <defs>
            <pattern id="{{ $id }}" width="{{ $spacing }}" height="{{ $spacing }}" patternUnits="userSpaceOnUse" patternTransform="rotate({{ $angle }})">
                @if ($text !== null)
                    <text x="0" y="30" fill="currentColor" opacity="{{ $opacity / 100 }}" font-size="16">{{ $text }}</text>
                @else
                    <image x-bind:href="@js($image)" x="0" y="0" width="{{ min(120, $spacing) }}" height="60" preserveAspectRatio="xMidYMid meet" opacity="{{ $opacity / 100 }}" x-on:error="failed = true" />
                @endif
            </pattern>
        </defs>
        <rect width="100%" height="100%" fill="url(#{{ $id }})" />
    </svg>
    @if ($image !== null)
        <p class="arch-content-stamp__error" role="status" x-show="failed" x-cloak>{{ __('architect::architect.content_stamp_image_error') }}</p>
    @endif
</div>
