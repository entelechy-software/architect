@props(['definitionClass' => ''])

@php
    if (! is_string($definitionClass)
        || ! class_exists($definitionClass)
        || ! is_subclass_of($definitionClass, \Entelechy\Architect\Navigator\Contracts\ProvidesNavigatorDefinition::class)) {
        throw new \InvalidArgumentException('Tabbed workspaces require a valid Navigator definition class.');
    }

    $definition = $definitionClass::definition();

    if (! $definition instanceof \Entelechy\Architect\Navigator\ArchitectNavigatorDefinition
        || $definition->type !== 'workspace-tabs'
        || $definition->workspaceDefinition === null) {
        throw new \InvalidArgumentException('Tabbed workspaces require a workspace-tabs Navigator definition.');
    }
@endphp

@livewire(
    \Entelechy\Architect\Navigator\Livewire\ModuleTabsManager::class,
    ['definitionClass' => $definitionClass]
)
