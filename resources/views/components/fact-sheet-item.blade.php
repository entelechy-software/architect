@props(['label', 'span' => 1])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A fact sheet item requires a non-empty label.');
    }
    $span = \Entelechy\Architect\Support\Style\LayoutOptions::columns('span', $span);
@endphp
<div {{ $attributes->class(['arch-fact-sheet__item'])->merge(['style' => "--arch-fact-span: {$span};"]) }}>
    <dt class="arch-fact-sheet__label">{{ $label }}</dt>
    <dd class="arch-fact-sheet__value">{{ $slot }}</dd>
</div>
