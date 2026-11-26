<?php

declare(strict_types=1);

namespace Entelechy\Architect\Insight\Explorer;

use Closure;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Interactive\Support\ClosurePayload;
use Entelechy\Architect\Support\ArchitectUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Lets people with the right permission look through a model's records with queries they build themselves, inside limits
 * the developer sets: which columns, which filters, which summaries, how many rows.
 *
 *   {{ Architect::explorer(Order::class)
 *       ->allowColumns(['id', 'status', 'total', 'created_at', 'customer.name' => 'Customer'])
 *       ->allowFilters(['status', 'total', 'created_at', 'customer.name'])
 *       ->allowGroups(['status', 'created_at'])
 *       ->allowAggregates(['count', 'sum', 'avg'])
 *       ->maxRows(5000)
 *       ->permission('reports.explore') }}
 *
 * Nothing outside those lists can be reached: the browser only ever sends keys, and every key is checked against the lists
 * (and against the model) on every request. Values are bound parameters, never part of the SQL.
 */
final class ExplorerBuilder implements Htmlable
{
    public const AGGREGATES = ['count', 'sum', 'avg', 'min', 'max'];

    public const MAX_ROWS_LIMIT = 50000;

    /** @var array<string, string> key => label */
    private array $columns = [];

    /** @var array<string, string> */
    private array $filters = [];

    /** @var array<string, string> */
    private array $groups = [];

    /** @var list<string> */
    private array $aggregates = [];

    /** @var list<string>|null */
    private ?array $defaultColumns = null;

    private ?string $sortBy = null;

    private string $sortDirection = 'asc';

    private int $maxRows = 1000;

    private int $perPage = 25;

    private ?string $permission = null;

    private bool $exportable = true;

    private ?string $title = null;

    private string $name = 'explorer';

    /** @var list<Closure> */
    private array $scopes = [];

    /** @var class-string<Model> */
    private readonly string $model;

    private ?ExplorerSchema $schema = null;

    /** @param  class-string<Model>  $model */
    private function __construct(string $model)
    {
        if (! class_exists($model) || ! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Architect::explorer() needs an Eloquent model class, '{$model}' given.");
        }

        $this->model = $model;
    }

    /** @param  class-string<Model>  $model */
    public static function make(string $model): self
    {
        return new self($model);
    }

    /**
     * The columns that can be shown. A list of keys, or key => label. A key is a column, an accessor, or a path through
     * one-to-one relations ('customer.name'); related and accessor columns are for showing (and, for related columns,
     * filtering) only: they cannot be sorted by.
     *
     * @param  array<int|string, string>  $columns
     */
    public function allowColumns(array $columns): self
    {
        $clone = clone $this;
        $clone->columns = self::keyed($columns, 'allowColumns');
        $clone->schema = null;

        return $clone;
    }

    /**
     * Which columns can be filtered. A list of keys, or key => label. Independent of what can be shown.
     *
     * @param  array<int|string, string>  $filters
     */
    public function allowFilters(array $filters): self
    {
        $clone = clone $this;
        $clone->filters = self::keyed($filters, 'allowFilters');
        $clone->schema = null;

        return $clone;
    }

    /**
     * Which columns the summary view can group by (columns of the model itself; a date column groups by day, month or year).
     *
     * @param  array<int|string, string>  $groups
     */
    public function allowGroups(array $groups): self
    {
        $clone = clone $this;
        $clone->groups = self::keyed($groups, 'allowGroups');
        $clone->schema = null;

        return $clone;
    }

    /**
     * Which summary functions are offered: count, sum, avg, min, max. Without any, there is no summary view.
     *
     * @param  list<string>  $functions
     */
    public function allowAggregates(array $functions): self
    {
        foreach ($functions as $function) {
            if (! in_array($function, self::AGGREGATES, true)) {
                throw new InvalidArgumentException('allowAggregates() knows '.implode(', ', self::AGGREGATES).", '{$function}' given.");
            }
        }

        $clone = clone $this;
        $clone->aggregates = array_values(array_unique($functions));

        return $clone;
    }

    /**
     * The columns shown to begin with (default: all allowed columns).
     *
     * @param  list<string>  $columns
     */
    public function defaultColumns(array $columns): self
    {
        $clone = clone $this;
        $clone->defaultColumns = array_values(array_unique($columns));

        return $clone;
    }

    /** How rows are ordered until the user picks a column. Must be a column of the model itself that can be shown. */
    public function defaultSort(string $column, string $direction = 'asc'): self
    {
        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException("defaultSort() direction must be 'asc' or 'desc', '{$direction}' given.");
        }

        $clone = clone $this;
        $clone->sortBy = $column;
        $clone->sortDirection = $direction;

        return $clone;
    }

    /** The most rows any query (and any export) can reach; more are cut off and the user is told. */
    public function maxRows(int $rows): self
    {
        if ($rows < 1 || $rows > self::MAX_ROWS_LIMIT) {
            throw new InvalidArgumentException('maxRows() must be between 1 and '.self::MAX_ROWS_LIMIT.", {$rows} given.");
        }

        $clone = clone $this;
        $clone->maxRows = $rows;

        return $clone;
    }

    public function perPage(int $rows): self
    {
        if ($rows < 1 || $rows > 200) {
            throw new InvalidArgumentException("perPage() must be between 1 and 200, {$rows} given.");
        }

        $clone = clone $this;
        $clone->perPage = $rows;

        return $clone;
    }

    /** The permission node the signed-in user must hold (checked by the app's PermissionResolver on every request). */
    public function permission(?string $node): self
    {
        $clone = clone $this;
        $clone->permission = $node !== null && trim($node) !== '' ? trim($node) : null;

        return $clone;
    }

    /**
     * Narrows what can ever be reached (a tenant, a status): applied to every query, export and count, and impossible
     * to remove from the browser. Receives the query and the signed-in user.
     *
     * @param  Closure(Builder<Model>, ?Authenticatable): mixed  $scope
     */
    public function scoped(Closure $scope): self
    {
        $clone = clone $this;
        $clone->scopes[] = $scope;

        return $clone;
    }

    /** Whether a "Download CSV" button is offered (on by default). */
    public function exportable(bool $exportable = true): self
    {
        $clone = clone $this;
        $clone->exportable = $exportable;

        return $clone;
    }

    public function title(?string $title): self
    {
        $clone = clone $this;
        $clone->title = $title;

        return $clone;
    }

    /** Identifies this explorer in the shared URL; give each one its own when a page has several. */
    public function name(string $name): self
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,40}$/', $name) !== 1) {
            throw new InvalidArgumentException("name() takes letters, digits, '-' and '_' (up to 40), '{$name}' given.");
        }

        $clone = clone $this;
        $clone->name = $name;

        return $clone;
    }

    /** @return class-string<Model> */
    public function getModel(): string
    {
        return $this->model;
    }

    /** @return array<string, string> */
    public function getColumns(): array
    {
        return $this->columns;
    }

    /** @return array<string, string> */
    public function getFilters(): array
    {
        return $this->filters;
    }

    /** @return array<string, string> */
    public function getGroups(): array
    {
        return $this->groups;
    }

    /** @return list<string> */
    public function getAggregates(): array
    {
        return $this->aggregates;
    }

    /** @return list<string> */
    public function getDefaultColumns(): array
    {
        $defaults = $this->defaultColumns ?? array_keys($this->columns);

        return array_values(array_filter($defaults, fn (string $key): bool => isset($this->columns[$key])));
    }

    public function getSortBy(): ?string
    {
        return $this->sortBy;
    }

    public function getSortDirection(): string
    {
        return $this->sortDirection;
    }

    public function getMaxRows(): int
    {
        return $this->maxRows;
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    public function getPermission(): ?string
    {
        return $this->permission;
    }

    public function isExportable(): bool
    {
        return $this->exportable;
    }

    public function getTitle(): string
    {
        return $this->title ?? Str::headline(class_basename($this->model)).' explorer';
    }

    public function getName(): string
    {
        return $this->name;
    }

    /** @return list<Closure> */
    public function getScopes(): array
    {
        return $this->scopes;
    }

    public function schema(): ExplorerSchema
    {
        return $this->schema ??= new ExplorerSchema($this->model, $this);
    }

    /** The label for a key: the one given, else the key written as words ('customer.name' => 'Customer name'). */
    public function labelFor(string $key): string
    {
        return $this->columns[$key] ?? $this->filters[$key] ?? $this->groups[$key] ?? Str::headline(str_replace('.', ' ', $key));
    }

    /** Whether the signed-in user may use the explorer at all. */
    public function isPermitted(): bool
    {
        if ($this->permission === null) {
            return true;
        }

        return app(PermissionResolver::class)->can(ArchitectUser::current(), $this->permission);
    }

    /**
     * Checks the developer's lists against the model: a typo, a hidden attribute or a to-many relation fails here, with
     * a message, instead of showing an empty column.
     *
     * @throws LogicException
     */
    public function validate(): void
    {
        if ($this->columns === []) {
            throw new LogicException('Architect::explorer() needs allowColumns() to say which columns can be shown.');
        }

        try {
            foreach (array_keys($this->columns + $this->filters + $this->groups) as $key) {
                $this->schema()->field($key);
            }

            foreach (array_keys($this->filters) as $key) {
                if (! $this->schema()->field($key)->isFilterable()) {
                    throw new InvalidArgumentException("'{$key}' cannot be filtered: it is not a database column of a type SQL can compare.");
                }
            }

            foreach (array_keys($this->groups) as $key) {
                if (! $this->schema()->field($key)->isGroupable()) {
                    throw new InvalidArgumentException("'{$key}' cannot be grouped by: only database columns of the model itself can.");
                }
            }

            if ($this->sortBy !== null && (! isset($this->columns[$this->sortBy]) || ! $this->schema()->field($this->sortBy)->isSortable())) {
                throw new InvalidArgumentException("defaultSort('{$this->sortBy}') must name a sortable column that is also in allowColumns().");
            }
        } catch (InvalidArgumentException $e) {
            throw new LogicException('Architect::explorer(): '.$e->getMessage(), 0, $e);
        }
    }

    public function render(): string
    {
        $this->validate();

        return Blade::render('<livewire:architect-explorer :payload="$payload" />', ['payload' => $this->toPayload()]);
    }

    public function toHtml(): string
    {
        return $this->render();
    }

    public function __toString(): string
    {
        return $this->render();
    }

    public function toPayload(): string
    {
        return ClosurePayload::encode([
            'model' => $this->model,
            'columns' => $this->columns,
            'filters' => $this->filters,
            'groups' => $this->groups,
            'aggregates' => $this->aggregates,
            'defaultColumns' => $this->defaultColumns,
            'sortBy' => $this->sortBy,
            'sortDirection' => $this->sortDirection,
            'maxRows' => $this->maxRows,
            'perPage' => $this->perPage,
            'permission' => $this->permission,
            'exportable' => $this->exportable,
            'title' => $this->title,
            'name' => $this->name,
            'scopes' => $this->scopes,
        ]);
    }

    /** @param  array<string, mixed>  $payload */
    public static function fromPayload(array $payload): self
    {
        /** @var class-string<Model> $model */
        $model = (string) $payload['model'];
        $builder = new self($model);

        $builder->columns = self::stringMap($payload['columns'] ?? []);
        $builder->filters = self::stringMap($payload['filters'] ?? []);
        $builder->groups = self::stringMap($payload['groups'] ?? []);
        $builder->aggregates = array_values(array_filter(is_array($payload['aggregates'] ?? null) ? $payload['aggregates'] : [], fn ($f): bool => is_string($f) && in_array($f, self::AGGREGATES, true)));
        $builder->defaultColumns = is_array($payload['defaultColumns'] ?? null) ? array_values(array_filter($payload['defaultColumns'], 'is_string')) : null;
        $builder->sortBy = is_string($payload['sortBy'] ?? null) ? $payload['sortBy'] : null;
        $builder->sortDirection = ($payload['sortDirection'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $builder->maxRows = max(1, min(self::MAX_ROWS_LIMIT, (int) ($payload['maxRows'] ?? 1000)));
        $builder->perPage = max(1, min(200, (int) ($payload['perPage'] ?? 25)));
        $builder->permission = is_string($payload['permission'] ?? null) ? $payload['permission'] : null;
        $builder->exportable = (bool) ($payload['exportable'] ?? true);
        $builder->title = is_string($payload['title'] ?? null) ? $payload['title'] : null;
        $builder->name = is_string($payload['name'] ?? null) ? $payload['name'] : 'explorer';
        $builder->scopes = array_values(array_filter(is_array($payload['scopes'] ?? null) ? $payload['scopes'] : [], fn ($s): bool => $s instanceof Closure));

        return $builder;
    }

    /**
     * @param  array<int|string, mixed>  $given
     * @return array<string, string>
     */
    private static function keyed(array $given, string $method): array
    {
        $keyed = [];

        foreach ($given as $key => $value) {
            [$key, $label] = is_int($key) ? [$value, null] : [$key, $value];

            if (! is_string($key) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*){0,'.ExplorerSchema::MAX_DEPTH.'}$/', $key) !== 1) {
                throw new InvalidArgumentException("{$method}() takes column keys such as 'status' or 'customer.name'; ".json_encode($key).' is not one.');
            }

            $keyed[$key] = is_string($label) && $label !== '' ? $label : Str::headline(str_replace('.', ' ', $key));
        }

        return $keyed;
    }

    /** @return array<string, string> */
    private static function stringMap(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $map = [];

        foreach ($value as $key => $label) {
            if (is_string($key) && is_string($label)) {
                $map[$key] = $label;
            }
        }

        return $map;
    }
}
