@props([
    'target' => null,
    'offset' => 0,
])

{{--
    Wraps any block of #fragment links (a table of contents, a hand-written sidebar) so the link of the section being
    read is highlighted as the page scrolls, and clicking one scrolls with room for a sticky header.

    <x-architect::scrollspy target="#article" :offset="96">
        <a href="#overview">Overview</a>
        <a href="#api">API</a>
    </x-architect::scrollspy>
--}}
<div {{ $attributes->class(['arch-scrollspy']) }}
     x-data="architectScrollspy({ target: @js($target), offset: @js((int) $offset) })">
    {{ $slot }}
</div>
