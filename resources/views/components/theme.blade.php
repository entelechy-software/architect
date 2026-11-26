@props([
    'name',
    'tag' => 'div',
])

@php
    // A theme scoped to this part of the page: its variables apply to everything inside, in light and dark, and nowhere else.
    $themeStyle = app(\Entelechy\Architect\Support\Theme\Themes::class)->scopedStyleTag((string) $name);
    $themeTag = in_array($tag, ['div', 'section', 'article', 'aside', 'main', 'header', 'footer', 'nav', 'span'], true) ? $tag : 'div';
@endphp
{!! $themeStyle !!}
<{{ $themeTag }} data-arch-theme="{{ $name }}" {{ $attributes }}>{{ $slot }}</{{ $themeTag }}>
