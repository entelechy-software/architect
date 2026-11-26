<?php

declare(strict_types=1);

namespace Entelechy\Architect\Insight\Explorer;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Looks the keys an Explorer was given up in the model, once, and says what each one is.
 *
 * A key is a column (`total`), an accessor (`full_name`) or a path through one-to-one relations (`customer.name`,
 * `customer.company.name`). Every relation on the path must be declared with a return type of BelongsTo, HasOne, MorphOne
 * or HasOneThrough: the method is only called once that type is known, so a key can never run an arbitrary method.
 * Attributes the model hides (passwords, tokens) are refused outright.
 */
final class ExplorerSchema
{
    public const MAX_DEPTH = 3;

    private const SINGLE_VALUED = [BelongsTo::class, HasOne::class, MorphOne::class, HasOneThrough::class];

    /** @var array<string, ExplorerField> */
    private array $fields = [];

    /** @var array<string, list<array<string, mixed>>> */
    private static array $columnCache = [];

    /** @param  class-string<Model>  $model */
    public function __construct(private readonly string $model, private readonly ExplorerBuilder $builder) {}

    /** @throws InvalidArgumentException when the key is not usable; the message says why. */
    public function field(string $key): ExplorerField
    {
        return $this->fields[$key] ??= $this->resolve($key);
    }

    public function has(string $key): bool
    {
        try {
            $this->field($key);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private function resolve(string $key): ExplorerField
    {
        $segments = explode('.', $key);

        if (count($segments) > self::MAX_DEPTH + 1 || array_filter($segments, fn (string $s): bool => preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $s) !== 1) !== []) {
            throw new InvalidArgumentException("'{$key}' is not a column name or a path of up to ".self::MAX_DEPTH.' relations and a column.');
        }

        $column = array_pop($segments);
        /** @var Model $owner */
        $owner = new $this->model;
        $relations = [];

        foreach ($segments as $segment) {
            $owner = $this->relatedModel($owner, $segment, $key);
            $relations[] = $segment;
        }

        if (in_array($column, $owner->getHidden(), true)) {
            throw new InvalidArgumentException("'{$key}' is hidden on ".class_basename($owner).' and cannot be explored. Expose it through an accessor with another name if it is safe to show.');
        }

        $database = in_array($column, self::columnNames($owner), true);

        if (! $database && ! $owner->hasAnyGetMutator($column) && ! array_key_exists($column, $owner->getCasts()) && ! in_array($column, $owner->getAppends(), true)) {
            throw new InvalidArgumentException("'{$key}' is neither a column nor an accessor of ".class_basename($owner).'.');
        }

        return new ExplorerField(
            key: $key,
            label: $this->builder->labelFor($key),
            relations: $relations,
            column: $column,
            owner: $owner::class,
            table: $owner->getTable(),
            type: $database ? self::typeOf($owner, $column) : ExplorerField::OTHER,
            database: $database,
        );
    }

    private function relatedModel(Model $owner, string $name, string $key): Model
    {
        if (! method_exists($owner, $name)) {
            throw new InvalidArgumentException("'{$key}': ".class_basename($owner)." has no relation '{$name}'.");
        }

        $returnType = (new ReflectionMethod($owner, $name))->getReturnType();
        $type = $returnType instanceof ReflectionNamedType ? $returnType->getName() : null;

        if ($type === null || ! is_subclass_of($type, Relation::class) && $type !== Relation::class) {
            throw new InvalidArgumentException("'{$key}': {$name}() must declare a relation return type (BelongsTo, HasOne, MorphOne or HasOneThrough) to be used.");
        }

        if (is_a($type, MorphTo::class, true) || ! $this->isSingleValued($type)) {
            throw new InvalidArgumentException("'{$key}': {$name}() is not a one-to-one relation. Only BelongsTo, HasOne, MorphOne and HasOneThrough can be shown in a row.");
        }

        /** @var Relation<Model, Model, mixed> $relation */
        $relation = $owner->{$name}();

        return $relation->getRelated();
    }

    private function isSingleValued(string $type): bool
    {
        foreach (self::SINGLE_VALUED as $allowed) {
            if (is_a($type, $allowed, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function columnNames(Model $model): array
    {
        return array_map(fn (array $column): string => (string) $column['name'], self::columns($model));
    }

    /** @return list<array<string, mixed>> */
    private static function columns(Model $model): array
    {
        $connection = $model->getConnection();
        $cacheKey = $connection->getName().'|'.$connection->getDatabaseName().'|'.$model->getTable();

        /** @var list<array<string, mixed>> $columns */
        $columns = self::$columnCache[$cacheKey] ??= $connection->getSchemaBuilder()->getColumns($model->getTable());

        return $columns;
    }

    private static function typeOf(Model $model, string $column): string
    {
        $cast = $model->getCasts()[$column] ?? null;

        if (is_string($cast)) {
            $base = strtolower(explode(':', $cast, 2)[0]);

            $fromCast = match (true) {
                in_array($base, ['int', 'integer', 'real', 'float', 'double', 'decimal'], true) => ExplorerField::NUMBER,
                in_array($base, ['bool', 'boolean'], true) => ExplorerField::BOOLEAN,
                in_array($base, ['date', 'immutable_date'], true) => ExplorerField::DATE,
                in_array($base, ['datetime', 'immutable_datetime', 'timestamp'], true) => ExplorerField::DATETIME,
                $base === 'string' => ExplorerField::STRING,
                str_starts_with($base, 'encrypted'), in_array($base, ['array', 'json', 'object', 'collection'], true) => ExplorerField::OTHER,
                default => null,
            };

            if ($fromCast !== null) {
                return $fromCast;
            }

            // An enum or custom cast stores a plain value in the column; read it from the schema.
        }

        foreach (self::columns($model) as $info) {
            if ($info['name'] !== $column) {
                continue;
            }

            $name = strtolower((string) ($info['type_name'] ?? ''));
            $full = strtolower((string) ($info['type'] ?? ''));

            return match (true) {
                $name === 'boolean' || $name === 'bool' || $full === 'tinyint(1)' => ExplorerField::BOOLEAN,
                Str::contains($name, ['json', 'blob', 'binary', 'bytea']) => ExplorerField::OTHER,
                Str::contains($name, ['datetime', 'timestamp']) => ExplorerField::DATETIME,
                $name === 'date' => ExplorerField::DATE,
                Str::contains($name, ['int', 'decimal', 'numeric', 'float', 'double', 'real', 'money', 'number']) => ExplorerField::NUMBER,
                default => ExplorerField::STRING,
            };
        }

        return ExplorerField::OTHER;
    }
}
