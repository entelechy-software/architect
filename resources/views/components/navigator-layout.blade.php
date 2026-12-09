@props(['definition' => null, 'definitionClass' => ''])

@php
    if ($definitionClass !== '') {
        if (! is_a($definitionClass, \Entelechy\Architect\Navigator\Contracts\ProvidesNavigatorDefinition::class, true)) {
            throw new \InvalidArgumentException('Navigator layout requires a valid navigator definition class.');
        }
        $definition = $definitionClass::definition();
    }
@endphp

@if ($definition === null)
    {{ $slot }}
@else
    <div class="arch-navigator-layout" data-position="{{ $definition->position }}">
        @if (in_array($definition->position, ['top', 'left'], true))
            <div class="arch-navigator-layout__nav">
                <x-architect::static :definition="$definition" :definition-class="$definitionClass" />
            </div>
        @endif
        <div class="arch-navigator-layout__content">{{ $slot }}</div>
        @if (in_array($definition->position, ['bottom', 'right'], true))
            <div class="arch-navigator-layout__nav">
                <x-architect::static :definition="$definition" :definition-class="$definitionClass" />
            </div>
        @endif
    </div>
@endif
