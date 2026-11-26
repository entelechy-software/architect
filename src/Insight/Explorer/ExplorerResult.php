<?php

declare(strict_types=1);

namespace Entelechy\Architect\Insight\Explorer;

/** What an Explorer query produced, ready to draw: headers, text cells, and the paging facts. */
final class ExplorerResult
{
    /**
     * @param  list<array{key: string, label: string, numeric: bool, sortKey: string|null}>  $headers  `sortKey` is what to pass to sorting, or null when the column cannot be sorted.
     * @param  list<list<string>>  $rows
     * @param  list<string>|null  $totals  A last row of totals, for a grouped summary.
     * @param  int  $total  Rows matching the query, counting no further than maxRows.
     * @param  bool  $truncated  Whether more rows matched than maxRows allows reaching.
     */
    public function __construct(
        public readonly string $mode,
        public readonly array $headers,
        public readonly array $rows,
        public readonly int $total,
        public readonly bool $truncated,
        public readonly int $page,
        public readonly int $pages,
        public readonly int $perPage,
        public readonly ?array $totals = null,
    ) {}

    public function from(): int
    {
        return $this->total === 0 ? 0 : (($this->page - 1) * $this->perPage) + 1;
    }

    public function to(): int
    {
        return $this->total === 0 ? 0 : $this->from() + count($this->rows) - 1;
    }
}
