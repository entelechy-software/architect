<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Export;

use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ArchitectDataModel;
use Entelechy\Architect\Table\Permissions\FieldVisibilityFilter;
use Entelechy\Architect\Table\Permissions\RedactionFilter;
use Entelechy\Architect\Table\Permissions\RowPolicy;
use Entelechy\Architect\Table\QueryContext;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The rows an export contains, prepared once for every format and for both ways of exporting (streamed to the browser, or
 * written to a file by a queued job).
 *
 * What a person may take away is decided here and nowhere else: the table's current search, filters and sort; the rows the
 * table's Laravel policy lets them view; only the columns they may see; redacted values masked; and, when they chose rows,
 * only those. `lines()` yields one list of plain values per row, in the order of `columns`.
 */
final class ExportData
{
    /** @var list<Column> */
    public readonly array $columns;

    /** Rows yielded so far, and so, once `lines()` is exhausted, the number of rows in the export. */
    public int $written = 0;

    /** Called with the number of rows written so far, after each row: for a job that reports progress. */
    public ?\Closure $onProgress = null;

    /** @var array<string, int> */
    private readonly array $allowed;

    /** @var array<int, true>|null */
    private readonly ?array $selected;

    private readonly ArchitectDataModel $dataModel;

    /**
     * @param  array<int, int>|null  $selectedIds
     */
    public function __construct(
        private readonly ArchitectTableDefinition $definition,
        private readonly QueryContext $context,
        ?array $selectedIds,
        private readonly ?Authenticatable $user,
        public readonly int $maxRows,
    ) {
        $dataModel = app($definition->dataModelClass);

        if (! $dataModel instanceof ArchitectDataModel) {
            throw new \LogicException('TableBuilder export: dataModelClass must implement ArchitectDataModel');
        }

        $this->dataModel = $dataModel;
        $visibility = app(FieldVisibilityFilter::class);
        $this->columns = $visibility->visibleColumns($user, $definition);
        $this->allowed = $visibility->allowedKeysForRow($this->columns);
        $this->selected = $selectedIds !== null && $selectedIds !== [] ? array_fill_keys($selectedIds, true) : null;
    }

    /** @return list<string> */
    public function headings(): array
    {
        return array_map(fn (Column $column): string => $column->getLabel(), $this->columns);
    }

    /**
     * @return \Generator<int, list<mixed>>
     */
    public function lines(): \Generator
    {
        $visibility = app(FieldVisibilityFilter::class);
        $redaction = app(RedactionFilter::class);

        foreach (self::viewable($this->definition, $this->dataModel, $this->user, ExportRowIterator::iterate($this->dataModel, $this->context, $this->maxRows)) as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : 0;

            if ($this->selected !== null && ! isset($this->selected[$id])) {
                continue;
            }

            $stripped = $redaction->redactRow($this->user, $this->columns, $visibility->stripRowUsingAllowed($row, $this->allowed));
            $line = [];

            foreach ($this->columns as $column) {
                $value = $stripped[$column->getKey()] ?? '';
                $line[] = is_bool($value) ? ($value ? 'Yes' : 'No') : (is_array($value) ? json_encode($value) : $value);
            }

            yield $line;
            $this->written++;

            if ($this->onProgress !== null) {
                ($this->onProgress)($this->written);
            }

            if ($this->written >= $this->maxRows) {
                return;
            }
        }
    }

    /**
     * The rows of an export the table's policy lets the user view (all of them for a table without a policy), asked in
     * batches so a large export does not run a query per row.
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @return \Generator<int, array<string, mixed>>
     */
    private static function viewable(ArchitectTableDefinition $definition, ArchitectDataModel $dataModel, ?Authenticatable $user, iterable $rows): \Generator
    {
        $policy = RowPolicy::for($definition, $dataModel->modelClass());

        if ($policy === null) {
            yield from $rows;

            return;
        }

        $batch = [];

        foreach ($rows as $row) {
            $batch[] = $row;

            if (count($batch) >= 200) {
                yield from $policy->apply($user, $batch)[0];
                $batch = [];
            }
        }

        if ($batch !== []) {
            yield from $policy->apply($user, $batch)[0];
        }
    }
}
