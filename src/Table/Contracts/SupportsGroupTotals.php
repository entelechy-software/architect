<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Contracts;

use Entelechy\Architect\Table\QueryContext;

/**
 * Optional: a data model that can say how many rows (across all pages, under the current search and filters) each value
 * of a column has, so a group header can show its real size and not just the part on the current page.
 */
interface SupportsGroupTotals
{
    /**
     * @return array<string, int> Row count per value of $column, keyed by the value as a string ('' for no value).
     */
    public function groupTotals(QueryContext $context, string $column): array;
}
