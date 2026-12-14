@props(['label', 'menus'])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A menubar requires a non-empty accessible label.');
    }
    if (! is_array($menus) || ! array_is_list($menus) || $menus === [] || count($menus) > 12) {
        throw new \InvalidArgumentException('A menubar requires a list of one to 12 menus.');
    }
    foreach ($menus as $__menu) {
        if (! is_array($__menu) || array_diff(array_keys($__menu), ['label', 'items', 'name']) !== [] || ! isset($__menu['label'], $__menu['items'])) {
            throw new \InvalidArgumentException('Each menubar menu needs a label and items, and may have a name.');
        }
    }
@endphp
{{-- A row of menus, as in an application window. Left/Right (following text direction) move between them, and between open menus. --}}
<div {{ $attributes->class(['arch-menubar']) }} role="menubar" aria-label="{{ $label }}" x-data="architectMenubar()"
     x-on:keydown="key($event)" x-on:focusin="focusin($event)" x-on:architect:menubar:move="move($event)">
    @foreach ($menus as $__menu)
        <x-architect::menu :label="$__menu['label']" :items="$__menu['items']" :name="$__menu['name'] ?? ''" variant="ghost" :bar="true" />
    @endforeach
</div>
