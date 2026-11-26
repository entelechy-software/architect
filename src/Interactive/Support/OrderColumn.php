<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Writes position numbers to a model's order column: a plain query, so no model events and no `updated_at`. */
final class OrderColumn
{
    private const CHUNK = 500;

    /**
     * Positions that need to change to make $orderedIds the order, numbered from $startAt. $current holds the stored
     * positions by id (null when a row has none yet).
     *
     * @param  list<string>  $orderedIds
     * @param  array<string, mixed>  $current
     * @return array<string, int>
     */
    public static function changes(array $orderedIds, array $current, int $startAt = 1): array
    {
        $changes = [];

        foreach ($orderedIds as $index => $id) {
            $position = $startAt + $index;

            if (($current[$id] ?? null) === null || (int) $current[$id] !== $position) {
                $changes[$id] = $position;
            }
        }

        return $changes;
    }

    /**
     * One UPDATE per 500 rows, in a transaction.
     *
     * @param  array<string, int>  $changes  id => new position
     * @param  array<string, int|string>  $keys  id => the key as the database holds it
     */
    public static function write(Model $model, string $column, array $changes, array $keys): void
    {
        if ($changes === []) {
            return;
        }

        DB::connection($model->getConnectionName())->transaction(function () use ($model, $column, $changes, $keys): void {
            foreach (array_chunk($changes, self::CHUNK, preserve_keys: true) as $chunk) {
                self::writeChunk($model, $column, $chunk, $keys);
            }
        });
    }

    /**
     * @param  array<string, int>  $changes
     * @param  array<string, int|string>  $keys
     */
    private static function writeChunk(Model $model, string $column, array $changes, array $keys): void
    {
        $connection = $model->getConnection();
        $grammar = $connection->getQueryGrammar();
        $table = $grammar->wrapTable($model->getTable());
        $wrappedColumn = $grammar->wrap($column);
        $keyColumn = $grammar->wrap($model->getKeyName());

        $whens = '';
        $bindings = [];

        foreach ($changes as $id => $position) {
            $whens .= ' WHEN ? THEN '.(int) $position;
            $bindings[] = $keys[(string) $id];
        }

        foreach (array_keys($changes) as $id) {
            $bindings[] = $keys[(string) $id];
        }

        $in = implode(', ', array_fill(0, count($changes), '?'));

        // Positions are inlined as integers: some databases refuse to assign an untyped bound value to an integer column.
        $connection->update("UPDATE {$table} SET {$wrappedColumn} = CASE {$keyColumn}{$whens} ELSE {$wrappedColumn} END WHERE {$keyColumn} IN ({$in})", $bindings);
    }
}
