<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Access;

use Entelechy\Architect\Table\ArchitectTableDefinition;

/** The same table with inline (row) editing. */
final class GovOrderInlineTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->formMode(create: 'slide-over', modify: 'inline')->build();
    }
}
