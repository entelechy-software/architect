<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Access;

use Entelechy\Architect\Table\ArchitectTableDefinition;

/** The same table, filed under the resource name `orders`. */
final class GovOrderNamedTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->resource('orders')->build();
    }
}
