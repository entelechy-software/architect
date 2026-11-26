<?php

declare(strict_types=1);

namespace Entelechy\Architect\Insight\Explorer;

use Illuminate\Database\Eloquent\Model;

/**
 * One column an Explorer may show, filter, sort or summarise, resolved against the model: where it lives (this model or
 * a one-to-one relation), what kind of value it holds, and which of those things it can therefore be used for.
 */
final class ExplorerField
{
    public const STRING = 'string';

    public const NUMBER = 'number';

    public const BOOLEAN = 'boolean';

    public const DATE = 'date';

    public const DATETIME = 'datetime';

    /** JSON, encrypted or otherwise unusable in SQL: shown, never filtered, sorted or summarised. */
    public const OTHER = 'other';

    /**
     * @param  list<string>  $relations  The relation names to walk from the root model to reach the column; empty for a column of the model itself.
     * @param  class-string<Model>  $owner  The model that holds the column.
     * @param  bool  $database  Whether the column is a real column of the owner's table (false for an accessor).
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly array $relations,
        public readonly string $column,
        public readonly string $owner,
        public readonly string $table,
        public readonly string $type,
        public readonly bool $database,
    ) {}

    public function isRelated(): bool
    {
        return $this->relations !== [];
    }

    public function relationPath(): string
    {
        return implode('.', $this->relations);
    }

    public function isDirect(): bool
    {
        return ! $this->isRelated() && $this->database;
    }

    public function isFilterable(): bool
    {
        return $this->database && $this->type !== self::OTHER;
    }

    /** Only a column of the model itself can be ordered by; a related column would need a join. */
    public function isSortable(): bool
    {
        return $this->isDirect() && $this->type !== self::OTHER;
    }

    public function isGroupable(): bool
    {
        return $this->isDirect() && $this->type !== self::OTHER;
    }

    public function isNumeric(): bool
    {
        return $this->type === self::NUMBER;
    }

    public function isTemporal(): bool
    {
        return in_array($this->type, [self::DATE, self::DATETIME], true);
    }

    /** Whether `$function` (sum, avg, min, max) can be computed over the column. */
    public function canAggregate(string $function): bool
    {
        if (! $this->isDirect()) {
            return false;
        }

        return match ($function) {
            'sum', 'avg' => $this->isNumeric(),
            'min', 'max' => $this->isNumeric() || $this->isTemporal(),
            default => false,
        };
    }
}
