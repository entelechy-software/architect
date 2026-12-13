<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Contracts;

use Entelechy\Architect\Contracts\ArchitectDefinitionProvider;
use Entelechy\Architect\Forms\ArchitectFormDefinition;

/**
 * Implemented by a host-app class exposing the static definition() method
 * that Forms\Livewire\FormEngine drives.
 */
interface ProvidesFormDefinition extends ArchitectDefinitionProvider
{
    /**
     * A form whose content depends on the page that mounts it (editing record 12, creating on a given date) may declare
     * `definition(array $context = [])` and read what the host passed as `:context="[...]"`; a context-free form can keep
     * declaring `definition()`.
     */
    public static function definition(): ArchitectFormDefinition;
}
