<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Grouping;

use Closure;

/**
 * How a table groups its rows. Built by TableBuilder::groupBy() and friends.
 *
 * $by is a column key ('status'), a dot path into the row ('customer.name'), or a closure receiving the row array and
 * returning the group key. Only a plain column key can be ordered in the database, which is what keeps a group together across
 * pages; the other two group the rows of the page being shown.
 */
final readonly class TableGrouping
{
    public function __construct(
        public string|Closure $by,
        public ?Closure $label = null,
        public ?Closure $summary = null,
        public bool $collapsedByDefault = false,
    ) {}

    /** The column the database can order by so groups are contiguous across pages, or null when it cannot. */
    public function orderColumn(): ?string
    {
        return is_string($this->by) && ! str_contains($this->by, '.') ? $this->by : null;
    }

    public function with(?Closure $label, ?Closure $summary, bool $collapsed): self
    {
        return new self($this->by, $label ?? $this->label, $summary ?? $this->summary, $collapsed);
    }
}
