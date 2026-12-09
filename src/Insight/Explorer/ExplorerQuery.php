<?php

declare(strict_types=1);

namespace Entelechy\Architect\Insight\Explorer;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Support\Number;
use Entelechy\Architect\Support\LocaleFormatter;
use LogicException;
use UnitEnum;

/**
 * Runs a normalised Explorer state against the model.
 *
 * Only keys that the state's normaliser already vetted are used, columns are always taken from the resolved field (never
 * from the request), and every user-supplied value is a bound parameter. The few fragments of raw SQL that exist are built
 * from identifiers the schema confirmed and from fixed strings (the date-bucket formats).
 *
 * @phpstan-import-type State from ExplorerState
 */
final class ExplorerQuery
{
    private const EXPORT_CHUNK = 500;

    /** @var State */
    private array $state;

    /** @param  array<array-key, mixed>  $state  Normalised again here, so a query can never run on anything the lists do not allow. */
    public function __construct(
        private readonly ExplorerBuilder $builder,
        array $state,
        private readonly ?Authenticatable $user,
    ) {
        $this->state = ExplorerState::normalise($state, $builder);
    }

    public function result(): ExplorerResult
    {
        return $this->state['mode'] === ExplorerState::MODE_SUMMARY ? $this->summary() : $this->rows();
    }

    /**
     * The query every request starts from: the model, the developer's scopes, then the user's filters.
     *
     * @return Builder<Model>
     */
    private function base(): Builder
    {
        /** @var Builder<Model> $query */
        $query = ($this->builder->getModel())::query();

        foreach ($this->builder->getScopes() as $scope) {
            $scope($query, $this->user);
        }

        foreach ($this->state['filters'] as $filter) {
            $this->applyFilter($query, $filter);
        }

        return $query;
    }

    // ── Rows ────────────────────────────────────────────────────────────────

    private function rows(): ExplorerResult
    {
        $schema = $this->builder->schema();
        $fields = array_map(fn (string $key): ExplorerField => $schema->field($key), $this->state['columns']);
        $perPage = $this->builder->getPerPage();
        $max = $this->builder->getMaxRows();

        $query = $this->base();
        $matching = $this->countUpTo($query, $max + 1);
        $shown = min($matching, $max);
        $pages = max(1, (int) ceil($shown / $perPage));
        $page = min($this->state['page'], $pages);
        $offset = ($page - 1) * $perPage;

        $models = $shown === 0
            ? []
            : $this->ordered($this->base())
                ->with($this->relationsFor($fields))
                ->offset($offset)
                ->limit(max(0, min($perPage, $shown - $offset)))
                ->get()
                ->all();

        return new ExplorerResult(
            mode: ExplorerState::MODE_ROWS,
            headers: array_map(fn (ExplorerField $field): array => [
                'key' => $field->key,
                'label' => $field->label,
                'numeric' => $field->isNumeric(),
                'sortKey' => $field->isSortable() ? $field->key : null,
            ], $fields),
            rows: array_values(array_map(fn (Model $model): array => $this->rowCells($model, $fields), $models)),
            total: $shown,
            truncated: $matching > $max,
            page: $page,
            pages: $pages,
            perPage: $perPage,
        );
    }

    /**
     * @param  list<ExplorerField>  $fields
     * @return list<string>
     */
    private function rowCells(Model $model, array $fields): array
    {
        return array_map(fn (ExplorerField $field): string => self::format(data_get($model, $field->key), $field), $fields);
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function ordered(Builder $query): Builder
    {
        $table = $query->getModel()->getTable();
        $query->select($table.'.*');

        $sort = $this->state['sort'];

        if ($sort !== null) {
            $query->orderBy($query->qualifyColumn($this->builder->schema()->field($sort['by'])->column), $sort['dir'] === 'desc' ? 'desc' : 'asc');
        }

        return $query->orderBy($query->getModel()->getQualifiedKeyName());
    }

    /**
     * @param  list<ExplorerField>  $fields
     * @return list<string>
     */
    private function relationsFor(array $fields): array
    {
        $relations = [];

        foreach ($fields as $field) {
            $path = [];

            foreach ($field->relations as $relation) {
                $path[] = $relation;
                $relations[implode('.', $path)] = true;
            }
        }

        return array_map('strval', array_keys($relations));
    }

    /**
     * Counts matching rows, but stops looking past `$limit` so a huge table is not scanned in full.
     *
     * @param  Builder<Model>  $query
     */
    private function countUpTo(Builder $query, int $limit): int
    {
        $inner = $query->reorder()->select($query->getModel()->getQualifiedKeyName())->limit($limit)->toBase();

        return (int) $query->getModel()->getConnection()->query()->fromSub($inner, 'arch_count')->count();
    }

    // ── Summary ─────────────────────────────────────────────────────────────

    private function summary(): ExplorerResult
    {
        $measures = $this->state['measures'];
        $groupBy = $this->state['group']['by'];
        $perPage = $this->builder->getPerPage();
        $max = $this->builder->getMaxRows();

        $headers = [];

        if ($groupBy !== '') {
            $headers[] = ['key' => 'group', 'label' => $this->groupLabel(), 'numeric' => false, 'sortKey' => 'group'];
        }

        foreach ($measures as $index => $measure) {
            $headers[] = ['key' => 'm'.$index, 'label' => $this->measureLabel($measure), 'numeric' => true, 'sortKey' => 'm'.$index];
        }

        if ($measures === []) {
            return new ExplorerResult(ExplorerState::MODE_SUMMARY, $headers, [], 0, false, 1, 1, $perPage);
        }

        $query = $this->base()->reorder()->toBase();
        $select = $groupBy !== '' ? [$this->groupExpression($query).' as arch_g'] : [];

        foreach ($measures as $index => $measure) {
            $select[] = $this->measureExpression($query, $measure).' as arch_m'.$index;
        }

        $totalsQuery = clone $query;
        // The expressions are built from identifiers the schema confirmed and fixed strings; no user value is in them.
        // @phpstan-ignore argument.type
        $query->selectRaw(implode(', ', $select));

        if ($groupBy !== '') {
            // @phpstan-ignore argument.type
            $query->groupByRaw($this->groupExpression($query));
            $sort = $this->state['sort'];
            $alias = $sort !== null && $sort['by'] !== 'group' ? 'arch_'.$sort['by'] : 'arch_g';
            // $alias is 'arch_g' or 'arch_m' plus the index of a measure that exists.
            // @phpstan-ignore argument.type
            $query->orderByRaw($alias.' '.($sort !== null && $sort['dir'] === 'desc' ? 'desc' : 'asc'));
            $query->limit($max + 1);
        }

        $found = $query->get();
        $truncated = $found->count() > $max;
        $all = $found->take($max)->values();
        $total = $all->count();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($this->state['page'], $pages);

        $rows = $all->slice(($page - 1) * $perPage, $perPage)->map(fn (object $row): array => $this->summaryCells($row))->values()->all();

        $totals = null;

        if ($groupBy !== '') {
            // @phpstan-ignore argument.type
            $totalsQuery->selectRaw(implode(', ', array_slice($select, 1)));
            $sums = $totalsQuery->first();
            $totals = [(string) __('architect::architect.explorer_total_all')];

            foreach ($measures as $index => $measure) {
                $totals[] = self::formatMeasure($sums->{'arch_m'.$index} ?? null);
            }
        }

        return new ExplorerResult(ExplorerState::MODE_SUMMARY, $headers, array_values($rows), $total, $truncated, $page, $pages, $perPage, $totals);
    }

    /** @return list<string> */
    private function summaryCells(object $row): array
    {
        $cells = [];

        if ($this->state['group']['by'] !== '') {
            $cells[] = $this->groupValue($row->arch_g ?? null);
        }

        foreach ($this->state['measures'] as $index => $measure) {
            $cells[] = self::formatMeasure($row->{'arch_m'.$index} ?? null);
        }

        return $cells;
    }

    private function groupLabel(): string
    {
        $group = $this->state['group'];
        $label = $this->builder->labelFor($group['by']);

        return $group['bucket'] !== '' ? $label.' ('.__($group['bucket']).')' : $label;
    }

    /** @param  array{fn: string, column: string}  $measure */
    private function measureLabel(array $measure): string
    {
        return match ($measure['fn']) {
            'count' => (string) __('architect::architect.explorer_measure_count'),
            'sum' => __('architect::architect.explorer_measure_sum', ['column' => $this->builder->labelFor($measure['column'])]),
            'avg' => __('architect::architect.explorer_measure_average', ['column' => $this->builder->labelFor($measure['column'])]),
            'min' => __('architect::architect.explorer_measure_lowest', ['column' => $this->builder->labelFor($measure['column'])]),
            'max' => __('architect::architect.explorer_measure_highest', ['column' => $this->builder->labelFor($measure['column'])]),
            default => $measure['fn'],
        };
    }

    private function groupValue(mixed $value): string
    {
        $field = $this->builder->schema()->field($this->state['group']['by']);

        if ($value === null || $value === '') {
            return (string) __('architect::architect.explorer_value_empty');
        }

        return self::format($value, $field);
    }

    private function groupExpression(BaseBuilder $query): string
    {
        $group = $this->state['group'];
        $field = $this->builder->schema()->field($group['by']);
        $column = $query->getGrammar()->wrap($field->table.'.'.$field->column);

        if (! $field->isTemporal()) {
            return $column;
        }

        $format = match ($group['bucket']) {
            'year' => ['%Y', 'YYYY', 'yyyy'],
            'day' => ['%Y-%m-%d', 'YYYY-MM-DD', 'yyyy-MM-dd'],
            default => ['%Y-%m', 'YYYY-MM', 'yyyy-MM'],
        };

        $driver = (new ($this->builder->getModel()))->getConnection()->getDriverName();

        return match ($driver) {
            'sqlite' => "strftime('{$format[0]}', {$column})",
            'mysql', 'mariadb' => "date_format({$column}, '{$format[0]}')",
            'pgsql' => "to_char({$column}, '{$format[1]}')",
            'sqlsrv' => "format({$column}, '{$format[2]}')",
            default => throw new LogicException("Grouping a date by day, month or year is not supported on the {$driver} database driver."),
        };
    }

    /** @param  array{fn: string, column: string}  $measure */
    private function measureExpression(BaseBuilder $query, array $measure): string
    {
        if ($measure['fn'] === 'count') {
            return 'count(*)';
        }

        $field = $this->builder->schema()->field($measure['column']);
        $function = match ($measure['fn']) {
            'sum' => 'sum',
            'avg' => 'avg',
            'min' => 'min',
            default => 'max',
        };

        return $function.'('.$query->getGrammar()->wrap($field->table.'.'.$field->column).')';
    }

    // ── Filters ─────────────────────────────────────────────────────────────

    /**
     * @param  Builder<Model>  $query
     * @param  array{column: string, op: string, value: string|int|float|null, value2: string|int|float|null}  $filter
     */
    private function applyFilter(Builder $query, array $filter): void
    {
        $field = $this->builder->schema()->field($filter['column']);

        if (! $field->isRelated()) {
            $this->condition($query, $field, $filter['op'], $filter['value'], $filter['value2']);

            return;
        }

        $path = $field->relationPath();

        match ($filter['op']) {
            'empty' => $query->where(fn (Builder $q) => $q->whereDoesntHave($path)
                ->orWhereHas($path, fn (Builder $inner) => $this->condition($inner, $field, 'empty', null, null))),
            default => $query->whereHas($path, fn (Builder $inner) => $this->condition($inner, $field, $filter['op'], $filter['value'], $filter['value2'])),
        };
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function condition(Builder $query, ExplorerField $field, string $op, string|int|float|null $value, string|int|float|null $value2): void
    {
        $column = $query->qualifyColumn($field->column);
        $isText = $field->type === ExplorerField::STRING;

        switch ($op) {
            case 'empty':
                $query->where(function (Builder $q) use ($column, $isText): void {
                    $q->whereNull($column);

                    if ($isText) {
                        $q->orWhere($column, '=', '');
                    }
                });
                break;
            case 'not_empty':
                $query->whereNotNull($column);

                if ($isText) {
                    $query->where($column, '<>', '');
                }
                break;
            case 'true':
                $query->where($column, '=', true);
                break;
            case 'false':
                $query->where($column, '=', false);
                break;
            case 'contains':
                $this->like($query, $column, '%'.self::escapeLike((string) $value).'%');
                break;
            case 'starts':
                $this->like($query, $column, self::escapeLike((string) $value).'%');
                break;
            case 'eq':
                $query->where($column, '=', $value);
                break;
            case 'neq':
                $query->where(fn (Builder $q) => $q->where($column, '<>', $value)->orWhereNull($column));
                break;
            case 'gt':
                $query->where($column, '>', $value);
                break;
            case 'gte':
                $query->where($column, '>=', $value);
                break;
            case 'lt':
                $query->where($column, '<', $value);
                break;
            case 'lte':
                $query->where($column, '<=', $value);
                break;
            case 'on':
                $query->whereDate($column, '=', (string) $value);
                break;
            case 'before':
                $query->whereDate($column, '<', (string) $value);
                break;
            case 'after':
                $query->whereDate($column, '>', (string) $value);
                break;
            case 'between':
                [$low, $high] = $value <= $value2 ? [$value, $value2] : [$value2, $value];

                if ($field->isTemporal()) {
                    $query->whereDate($column, '>=', (string) $low)->whereDate($column, '<=', (string) $high);
                } else {
                    $query->whereBetween($column, [$low, $high]);
                }
                break;
            default:
                throw new LogicException("Unknown explorer operator '{$op}'.");
        }
    }

    /** @param  Builder<Model>  $query */
    private function like(Builder $query, string $column, string $pattern): void
    {
        $wrapped = $query->getQuery()->getGrammar()->wrap($column);
        // @phpstan-ignore argument.type
        $query->whereRaw($wrapped." like ? escape '!'", [$pattern]);
    }

    /** `!` is the escape character, so a typed `%`, `_` or `!` matches itself instead of acting as a wildcard. */
    public static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    // ── Export ──────────────────────────────────────────────────────────────

    /**
     * Every row the query reaches (at most maxRows), as text cells, for a download. The first element is the header row.
     *
     * @return \Generator<int, list<string>>
     */
    public function export(): \Generator
    {
        if ($this->state['mode'] === ExplorerState::MODE_SUMMARY) {
            $summary = $this->summary();
            yield array_column($summary->headers, 'label');

            foreach ($summary->rows as $row) {
                yield $row;
            }

            return;
        }

        $schema = $this->builder->schema();
        $fields = array_map(fn (string $key): ExplorerField => $schema->field($key), $this->state['columns']);

        yield array_map(fn (ExplorerField $field): string => $field->label, $fields);

        $max = $this->builder->getMaxRows();
        $written = 0;

        while ($written < $max) {
            $models = $this->ordered($this->base())
                ->with($this->relationsFor($fields))
                ->offset($written)
                ->limit(min(self::EXPORT_CHUNK, $max - $written))
                ->get();

            if ($models->isEmpty()) {
                return;
            }

            foreach ($models as $model) {
                yield $this->rowCells($model, $fields);
                $written++;
            }

            if ($models->count() < self::EXPORT_CHUNK) {
                return;
            }
        }
    }

    // ── Formatting ──────────────────────────────────────────────────────────

    public static function format(mixed $value, ExplorerField $field): string
    {
        $text = match (true) {
            $value === null => '',
            is_bool($value) => $value ? (string) __('architect::architect.explorer_value_yes') : (string) __('architect::architect.explorer_value_no'),
            $value instanceof DateTimeInterface => $value->format($field->type === ExplorerField::DATE ? 'Y-m-d' : 'Y-m-d H:i'),
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof Arrayable => (string) json_encode($value->toArray()),
            is_array($value) => (string) json_encode($value),
            is_scalar($value) => $field->type === ExplorerField::BOOLEAN && ($value === 0 || $value === 1 || $value === '0' || $value === '1')
                ? ((bool) $value ? (string) __('architect::architect.explorer_value_yes') : (string) __('architect::architect.explorer_value_no'))
                : (string) $value,
            $value instanceof \Stringable => (string) $value,
            default => (string) json_encode($value),
        };

        return mb_strlen($text) > 2000 ? mb_substr($text, 0, 2000).'…' : $text;
    }

    private static function formatMeasure(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_numeric($value)) {
            if (extension_loaded('intl')) {
                $number = is_int($value) ? $value : (float) $value;
                $formatted = Number::format($number, maxPrecision: 2, locale: LocaleFormatter::locale());

                if (is_string($formatted)) {
                    return $formatted;
                }
            }

            return str_contains((string) $value, '.') || is_float($value)
                ? rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.')
                : (string) $value;
        }

        return (string) $value;
    }
}
