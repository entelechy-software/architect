@props([
    'menu' => null,
    'items' => [],
    'name' => null,
    'selector' => null,
    'mirror' => null,
    'longPress' => 450,
    'tag' => 'div',
])

{{--
    Attaches a right-click / long-press / Shift+F10 menu to this element, or to every descendant matching `selector`.

    <x-architect::context-menu :menu="$menu" selector="[data-file]">
        <div data-file data-context='{"id": 4}' tabindex="0">report.pdf</div>
    </x-architect::context-menu>

    `mirror` builds the menu from the buttons and links inside each target that match this selector instead of from items
    (this is how a table's row actions become its row menu).
--}}
@php
    $contextMenu = $menu ?? \Entelechy\Architect\Elemental\ContextMenu::fromArray($name ?? 'context-menu', $items);
    $tag = in_array($tag, ['div', 'section', 'article', 'ul', 'ol', 'tbody', 'nav', 'span', 'main', 'aside'], true) ? $tag : 'div';
@endphp
<{{ $tag }} {{ $attributes->class(['arch-context-host']) }}
     x-data="architectContextMenu({
        name: @js($name ?? $contextMenu->getName()),
        items: @js($contextMenu->toArray()),
        selector: @js($selector),
        mirror: @js($mirror),
        longPress: @js((int) $longPress),
        messages: @js(['menu' => __('Context menu')]),
     })">
    {{ $slot }}
</{{ $tag }}>
