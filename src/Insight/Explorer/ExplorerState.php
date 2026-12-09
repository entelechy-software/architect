<?php

declare(strict_types=1);

namespace Entelechy\Architect\Insight\Explorer;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * What the user has asked the Explorer for, and the one place that decides whether each part of it is allowed.
 *
 * The state comes from the browser (Livewire properties, a shared URL), so it is treated as untrusted: `normalise()`
 * runs on every request and rebuilds it from scratch, keeping only what the developer's lists, the model and the
 * operator tables allow, and coercing every value to its column's type. Anything else is dropped, never "fixed up" into
 * something that might reach SQL.
 *
 * @phpstan-type Filter array{column: string, op: string, value: string|int|float|null, value2: string|int|float|null}
 * @phpstan-type Measure array{fn: string, column: string}
 * @phpstan-type State array{mode: string, columns: list<string>, filters: list<Filter>, sort: array{by: string, dir: string}|null, group: array{by: string, bucket: string}, measures: list<Measure>, page: int}
 */
final class ExplorerState
{
    public const MODE_ROWS = 'rows';

    public const MODE_SUMMARY = 'summary';

    public const BUCKETS = ['day', 'month', 'year'];

    public const MAX_FILTERS = 10;

    public const MAX_MEASURES = 6;

    private const MAX_TEXT = 255;

    /** @var array<string, array<string, string>> */
    private const OPERATORS = [
        ExplorerField::STRING => [
            'contains' => 'contains',
            'eq' => 'is',
            'neq' => 'is not',
            'starts' => 'starts with',
            'empty' => 'is empty',
            'not_empty' => 'is not empty',
        ],
        ExplorerField::NUMBER => [
            'eq' => '=',
            'neq' => '≠',
            'gt' => '>',
            'gte' => '≥',
            'lt' => '<',
            'lte' => '≤',
            'between' => 'between',
            'empty' => 'is empty',
            'not_empty' => 'is not empty',
        ],
        ExplorerField::BOOLEAN => [
            'true' => 'is yes',
            'false' => 'is no',
            'empty' => 'is empty',
            'not_empty' => 'is not empty',
        ],
        ExplorerField::DATE => [
            'on' => 'on',
            'before' => 'before',
            'after' => 'after',
            'between' => 'between',
            'empty' => 'is empty',
            'not_empty' => 'is not empty',
        ],
        ExplorerField::DATETIME => [
            'on' => 'on',
            'before' => 'before',
            'after' => 'after',
            'between' => 'between',
            'empty' => 'is empty',
            'not_empty' => 'is not empty',
        ],
    ];

    private const NO_VALUE = ['empty', 'not_empty', 'true', 'false'];

    /** @return array<string, string> operator => label */
    public static function operatorsFor(string $type): array
    {
        return self::OPERATORS[$type] ?? [];
    }

    /** @return State */
    public static function defaults(ExplorerBuilder $builder): array
    {
        $sort = $builder->getSortBy() !== null ? ['by' => $builder->getSortBy(), 'dir' => $builder->getSortDirection()] : null;

        return [
            'mode' => self::MODE_ROWS,
            'columns' => $builder->getDefaultColumns(),
            'filters' => [],
            'sort' => $sort,
            'group' => ['by' => '', 'bucket' => ''],
            'measures' => [],
            'page' => 1,
        ];
    }

    public static function summaryAvailable(ExplorerBuilder $builder): bool
    {
        return $builder->getAggregates() !== [];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return State
     */
    public static function normalise(array $raw, ExplorerBuilder $builder): array
    {
        $state = self::defaults($builder);
        $schema = $builder->schema();

        $mode = $raw['mode'] ?? self::MODE_ROWS;
        $state['mode'] = $mode === self::MODE_SUMMARY && self::summaryAvailable($builder) ? self::MODE_SUMMARY : self::MODE_ROWS;

        if (is_array($raw['columns'] ?? null)) {
            $chosen = array_flip(array_filter($raw['columns'], 'is_string'));
            $columns = array_values(array_filter(array_keys($builder->getColumns()), fn (string $key): bool => isset($chosen[$key])));
            $state['columns'] = $columns !== [] ? $columns : $state['columns'];
        }

        if (is_array($raw['filters'] ?? null)) {
            foreach (array_slice(array_values($raw['filters']), 0, self::MAX_FILTERS) as $candidate) {
                if (is_array($candidate)) {
                    [$filter] = self::checkFilter($candidate, $builder);

                    if ($filter !== null) {
                        $state['filters'][] = $filter;
                    }
                }
            }
        }

        $group = is_array($raw['group'] ?? null) ? $raw['group'] : [];
        $groupBy = is_string($group['by'] ?? null) ? $group['by'] : '';

        if ($groupBy !== '' && isset($builder->getGroups()[$groupBy]) && $schema->field($groupBy)->isGroupable()) {
            $field = $schema->field($groupBy);
            $bucket = is_string($group['bucket'] ?? null) ? $group['bucket'] : '';
            $state['group'] = [
                'by' => $groupBy,
                'bucket' => $field->isTemporal() ? (in_array($bucket, self::BUCKETS, true) ? $bucket : 'month') : '',
            ];
        }

        if (is_array($raw['measures'] ?? null)) {
            foreach (array_slice(array_values($raw['measures']), 0, self::MAX_MEASURES) as $candidate) {
                $measure = is_array($candidate) ? self::checkMeasure($candidate, $builder) : null;

                if ($measure !== null && ! in_array($measure, $state['measures'], true)) {
                    $state['measures'][] = $measure;
                }
            }
        }

        if ($state['mode'] === self::MODE_SUMMARY && $state['measures'] === [] && in_array('count', $builder->getAggregates(), true)) {
            $state['measures'][] = ['fn' => 'count', 'column' => ''];
        }

        $state['sort'] = self::checkSort(array_key_exists('sort', $raw) ? $raw['sort'] : $state['sort'], $state, $builder);

        $page = $raw['page'] ?? 1;
        $state['page'] = is_numeric($page) ? max(1, min(100000, (int) $page)) : 1;

        return $state;
    }

    /**
     * Validates one filter. Returns the cleaned filter, or a message saying what is wrong with it.
     *
     * @param  array<array-key, mixed>  $candidate
     * @return array{0: Filter|null, 1: string|null}
     */
    public static function checkFilter(array $candidate, ExplorerBuilder $builder): array
    {
        $column = $candidate['column'] ?? null;
        $op = $candidate['op'] ?? null;

        if (! is_string($column) || $column === '' || ! isset($builder->getFilters()[$column])) {
            return [null, __('architect::architect.explorer_filter_column_required')];
        }

        $field = $builder->schema()->field($column);
        $operators = self::operatorsFor($field->type);

        if (! is_string($op) || ! isset($operators[$op])) {
            return [null, __('architect::architect.explorer_filter_operator', ['column' => $builder->labelFor($column)])];
        }

        $value = null;
        $value2 = null;

        if (! in_array($op, self::NO_VALUE, true)) {
            [$value, $error] = self::coerce($candidate['value'] ?? null, $field->type);

            if ($error !== null) {
                return [null, $error];
            }

            if ($op === 'between') {
                [$value2, $error] = self::coerce($candidate['value2'] ?? null, $field->type);

                if ($error !== null) {
                    return [null, $error];
                }
            }
        }

        return [['column' => $column, 'op' => $op, 'value' => $value, 'value2' => $value2], null];
    }

    /** @return array{0: string|int|float|null, 1: string|null} */
    private static function coerce(mixed $input, string $type): array
    {
        if (! is_string($input) && ! is_int($input) && ! is_float($input)) {
            return [null, __('architect::architect.explorer_filter_value_required')];
        }

        $text = trim((string) $input);

        if ($text === '') {
            return [null, __('architect::architect.explorer_filter_value_required')];
        }

        if (mb_strlen($text) > self::MAX_TEXT || ! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            return [null, __('architect::architect.explorer_filter_value_invalid')];
        }

        if ($type === ExplorerField::NUMBER) {
            if (! is_numeric($text) || ! is_finite((float) $text) || abs((float) $text) > 1.0e15) {
                return [null, __('architect::architect.explorer_filter_number_required')];
            }

            return [0 + $text, null];
        }

        if ($type === ExplorerField::DATE || $type === ExplorerField::DATETIME) {
            try {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $text);
            } catch (Throwable) {
                $date = null;
            }

            if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $text) {
                return [null, __('architect::architect.explorer_filter_date_format')];
            }

            return [$text, null];
        }

        return [$text, null];
    }

    /**
     * @param  array<array-key, mixed>  $candidate
     * @return Measure|null
     */
    private static function checkMeasure(array $candidate, ExplorerBuilder $builder): ?array
    {
        $fn = $candidate['fn'] ?? null;
        $column = $candidate['column'] ?? '';

        if (! is_string($fn) || ! in_array($fn, $builder->getAggregates(), true)) {
            return null;
        }

        if ($fn === 'count') {
            return ['fn' => 'count', 'column' => ''];
        }

        if (! is_string($column) || ! isset($builder->getColumns()[$column]) || ! $builder->schema()->field($column)->canAggregate($fn)) {
            return null;
        }

        return ['fn' => $fn, 'column' => $column];
    }

    /**
     * @param  State  $state
     * @return array{by: string, dir: string}|null
     */
    private static function checkSort(mixed $sort, array $state, ExplorerBuilder $builder): ?array
    {
        if (! is_array($sort) || ! is_string($sort['by'] ?? null)) {
            return $state['mode'] === self::MODE_SUMMARY && $state['group']['by'] !== '' ? ['by' => 'group', 'dir' => 'asc'] : ($state['mode'] === self::MODE_ROWS ? self::defaults($builder)['sort'] : null);
        }

        $by = $sort['by'];
        $dir = ($sort['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        if ($state['mode'] === self::MODE_ROWS) {
            if (isset($builder->getColumns()[$by]) && $builder->schema()->field($by)->isSortable()) {
                return ['by' => $by, 'dir' => $dir];
            }

            return self::defaults($builder)['sort'];
        }

        if ($by === 'group' && $state['group']['by'] !== '') {
            return ['by' => 'group', 'dir' => $dir];
        }

        if (preg_match('/^m([0-9]+)$/', $by, $match) === 1 && isset($state['measures'][(int) $match[1]])) {
            return ['by' => $by, 'dir' => $dir];
        }

        return $state['group']['by'] !== '' ? ['by' => 'group', 'dir' => 'asc'] : null;
    }
}
