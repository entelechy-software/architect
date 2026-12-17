<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Http;

use Entelechy\Architect\Contracts\TenantResolver;
use Entelechy\Architect\Support\ArchitectUser;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Permissions\PermissionGate;
use Entelechy\Architect\Tenancy\Contracts\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Generic lookup endpoint for all TableBuilder lookup columns.
 *
 * Served at `/_architect/lookup` (registered in ArchitectServiceProvider behind
 * `auth:{architect.auth_guard}`). The person must be allowed to read the table
 * the column belongs to. Used by:
 *
 *   - Slide-out / page-mode create form (form-input.blade.php)
 *   - Import wizard preview lookup error cells (_step-preview.blade.php)
 *
 * Column declarations supply all the metadata the endpoint needs:
 *
 *   ->rules('required|exists:activities,id')   ← table + key column
 *   ->rules('required|exists:'.Activity::class.',id')  ← model: its scopes
 *                                                 and tenant scope apply
 *   ->editAs('activity_id')                    ← FK to write
 *   ->importResolveBy                          ← default label/search col
 *   ->searchColumns([...])                     ← multi-column search
 *   ->labelUsing(fn ($r) => ...)               ← custom label formatter
 *   ->cascadeFrom('activity_id')               ← ?parent= filter
 *
 * Tenancy: the lookup runs on the tenant's connection when the TenantResolver
 * names one. With row-level tenancy active (a non-empty tenant identifier) the
 * rule must name a model, so its HasTenantScope column can be applied; a bare
 * table name is refused rather than listing every tenant's rows.
 *
 * @see Column::source()  Explicit URL override (external APIs only)
 */
final class LookupController
{
    public function __invoke(Request $request): JsonResponse
    {
        $definitionClass = (string) $request->query('definition', '');
        $columnKey = (string) $request->query('column', '');
        $term = trim((string) $request->query('q', ''));
        $parent = $request->query('parent');
        // `extra` is forwarded by columns using ->extraDataFrom() but only
        // consumed by custom ->source() endpoints; the auto-lookup ignores it.
        $autoload = (bool) $request->query('autoload', false);
        $limitParam = $request->query('limit');
        $limit = is_numeric($limitParam) ? max(1, min(500, (int) $limitParam)) : 50;

        // Only a table definition is accepted, and it is never built: definition() is static. Anything else gets the
        // same 404, so the endpoint cannot be used to construct arbitrary classes or probe which ones exist.
        if ($definitionClass === '' || ! class_exists($definitionClass) || ! is_subclass_of($definitionClass, ProvidesTableDefinition::class)) {
            throw new HttpException(404, 'Unknown definition');
        }

        /** @var class-string<ProvidesTableDefinition> $definitionClass */
        $def = $definitionClass::definition();

        // A lookup reads another table on the table's behalf, so it needs the same right as reading the table.
        app(PermissionGate::class)->assertCanRead(ArchitectUser::current(), $def);

        $column = $this->findColumn($def, $columnKey);
        $plan = $this->planFor($column);

        $labelCol = $column->getImportResolveBy() ?? 'name';
        if ($labelCol === 'id') {
            // 'id' means "no resolution" for the importer — for display we fall back to 'name'
            $labelCol = 'name';
        }
        $searchCols = $column->getSearchColumns() ?? [$labelCol];
        $labelCallback = $column->getLabelUsing();
        $optGroupsCol = $column->getOptGroupsColumn();

        // When a labelUsing callback derives the display text from multiple
        // columns (e.g. members: first_name + last_name), $labelCol may not
        // exist on the table at all (members has no 'name' column). Only
        // include it in SELECT / ORDER BY when no callback is present.
        $baseCols = $labelCallback !== null
            ? array_merge(['id'], $searchCols)
            : array_merge(['id', $labelCol], $searchCols);
        if ($optGroupsCol !== null) {
            $baseCols[] = $optGroupsCol;
        }
        $selectCols = array_values(array_unique($baseCols));
        $orderCol = $labelCallback !== null ? ($searchCols[0] ?? 'id') : $labelCol;

        // Multi-item reverse-lookup — used by MultiTagFilter to restore selected
        // option labels when re-opening the filter panel with active values.
        // A single request handles all missing IDs: ?ids[]=1&ids[]=3
        $idsLookup = $request->query('ids');
        if (is_array($idsLookup) && count($idsLookup) > 0) {
            $ids = array_values(array_map('intval', array_filter($idsLookup, 'is_numeric')));
            $rows = $this->newQuery($plan, $def)
                ->whereIn('id', $ids)
                ->get($selectCols);

            $results = $rows->map(function (object $row) use ($labelCallback, $labelCol): array {
                $text = $labelCallback !== null
                    ? (string) ($labelCallback)($row)
                    : (string) ($row->{$labelCol} ?? '');

                return ['id' => (int) $row->id, 'text' => $text];
            })->values();

            return response()->json($results);
        }

        // Single-item reverse-lookup — used by LookupFilter to restore the
        // selected option label when re-opening the filter panel with an active value.
        $idLookup = $request->query('id');
        if ($idLookup !== null && is_numeric($idLookup)) {
            $row = $this->newQuery($plan, $def)
                ->where('id', (int) $idLookup)
                ->first($selectCols);

            if (! $row) {
                return response()->json([]);
            }

            $text = $labelCallback !== null
                ? (string) ($labelCallback)($row)
                : (string) ($row->{$labelCol} ?? '');

            return response()->json([['id' => (int) $row->id, 'text' => $text]]);
        }

        $query = $this->newQuery($plan, $def);

        // Skip the LIKE clause when autoload is requested with no search term:
        // the dropdown opened without typing and we just want the latest N rows.
        if ($term !== '') {
            // Honour the column's opt-in search mode (default 'contains' for
            // back-compat). 'starts_with' lets MySQL use a B-tree index and
            // turns a full table scan into an index range seek.
            $likePattern = $column->getLookupSearchMode() === 'starts_with'
                ? $term.'%'
                : '%'.$term.'%';

            $query->where(function ($q) use ($searchCols, $likePattern): void {
                foreach ($searchCols as $col) {
                    $q->orWhere($col, 'like', $likePattern);
                }
            });
        }

        // Cascading: parent FK restricts results (e.g. positions per activity).
        // $childColumn: null = use parent key name; false = frontend-only (skip WHERE).
        $cascadeFrom = $column->getCascadeFrom();
        $childColumn = $column->getCascadeChildColumn() ?? $cascadeFrom;
        if ($cascadeFrom !== null && is_string($childColumn) && $parent !== null && is_numeric($parent)) {
            $query->where($childColumn, (int) $parent);
        }

        // For autoload, sort newest first so the user sees the most
        // recently created records by default; otherwise sort by label.
        if ($autoload && $term === '') {
            $query->orderByDesc('id');
        } else {
            if ($optGroupsCol !== null) {
                $query->orderBy($optGroupsCol);
            }
            $query->orderBy($orderCol);
        }

        $rows = $query->limit($limit)->get($selectCols);

        $mapped = $rows->map(function (object $row) use ($labelCallback, $labelCol, $optGroupsCol): array {
            $text = $labelCallback !== null
                ? (string) ($labelCallback)($row)
                : (string) ($row->{$labelCol} ?? '');

            return [
                'id' => (int) $row->id,
                'text' => $text,
                'group' => $optGroupsCol !== null ? (string) ($row->{$optGroupsCol} ?? '') : null,
            ];
        });

        // optGroups: emit nested grouped results — [{text, children: [...]}, ...]
        if ($optGroupsCol !== null) {
            $grouped = $mapped
                ->groupBy('group')
                ->map(fn ($items, $groupName) => [
                    'text' => (string) $groupName,
                    'children' => $items->map(fn ($i) => ['id' => $i['id'], 'text' => $i['text']])
                        ->values()
                        ->all(),
                ])
                ->values();

            return response()->json($grouped);
        }

        $results = $mapped->map(fn ($i) => ['id' => $i['id'], 'text' => $i['text']])->values();

        return response()->json($results);
    }

    /**
     * Build a lookup URL for the given definition and column.
     *
     * No signed URL is needed: the endpoint requires a signed-in user who
     * can read the definition, and only accepts table definition classes.
     */
    public static function urlFor(string $definitionClass, string $columnKey): string
    {
        return route('architect.lookup', [
            'definition' => $definitionClass,
            'column' => $columnKey,
        ]);
    }

    private function findColumn(ArchitectTableDefinition $def, string $key): Column
    {
        foreach ($def->columns as $column) {
            if ($column->getKey() === $key) {
                return $column;
            }
        }

        throw new HttpException(404, 'Unknown column "'.$key.'"');
    }

    /**
     * @param  array{table: string, model: class-string<Model>|null}  $plan
     */
    private function newQuery(array $plan, ArchitectTableDefinition $def): Builder
    {
        $tenant = app(TenantResolver::class)->resolve();

        if ($plan['model'] !== null) {
            $modelClass = $plan['model'];
            $eloquent = $tenant->connection !== null ? $modelClass::on($tenant->connection) : $modelClass::query();

            if ($tenant->identifier !== '' && is_subclass_of($modelClass, HasTenantScope::class)) {
                $eloquent->where($eloquent->getModel()->qualifyColumn($modelClass::tenantScopeColumn()), $tenant->identifier);
            }

            // toBase() keeps the model's global scopes (soft deletes included) and returns plain rows.
            return $eloquent->toBase();
        }

        if ($tenant->identifier !== '') {
            throw new HttpException(422, "Row-level tenancy is active, so the lookup's exists: rule must name a model (exists:App\\Models\\Model,id) for its tenant scope to apply.");
        }

        return DB::connection($tenant->connection ?? $this->resolveConnection($def))->table($plan['table']);
    }

    /**
     * @return array{table: string, model: class-string<Model>|null}
     */
    private function planFor(Column $column): array
    {
        $rules = (string) $column->getRules();

        if (! preg_match('/(?:^|\|)exists:([^|]+)/i', $rules, $m)) {
            throw new HttpException(422, 'Column has no exists: rule — cannot auto-derive lookup table');
        }

        $params = explode(',', $m[1]);
        $table = trim($params[0]);

        // Strip connection prefix if present (`customer.activities` → `activities`).
        if (str_contains($table, '.')) {
            $table = substr($table, (int) strpos($table, '.') + 1);
        }

        if (str_contains($table, '\\')) {
            if (! class_exists($table) || ! is_subclass_of($table, Model::class)) {
                throw new HttpException(422, 'The lookup column\'s exists: rule names a class that is not an Eloquent model');
            }

            /** @var class-string<Model> $table */
            return ['table' => (new $table)->getTable(), 'model' => $table];
        }

        return ['table' => $table, 'model' => null];
    }

    private function resolveConnection(ArchitectTableDefinition $def): ?string
    {
        try {
            $dataModel = app($def->dataModelClass);
            $modelClass = $dataModel->modelClass();

            /** @var Model $model */
            $model = new $modelClass;

            return $model->getConnectionName();
        } catch (\Throwable) {
            return null;
        }
    }
}
