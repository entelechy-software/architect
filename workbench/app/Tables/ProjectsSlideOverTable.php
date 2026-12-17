<?php

declare(strict_types=1);

namespace Workbench\App\Tables;

use Entelechy\Architect\Table\ArchitectTableDefinition;

/** The same projects, created and edited in a slide-over panel. */
final class ProjectsSlideOverTable extends ProjectsTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->formMode(create: 'slide-over', modify: 'slide-over')->build();
    }
}
