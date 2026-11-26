<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Permissions;

use Entelechy\Architect\Access\Policies\PolicyAuthorizer;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Applies a table's Laravel policy to the rows of a page: rows the user may not `view` are left out, and for the rest each
 * row records what the user may do (`update`, `delete`, and any ability a row action asks for), so the table can hide buttons
 * that would be refused.
 *
 * The page is already cut by then, so a page with hidden rows is short and the total still counts them. Narrow the query
 * (the data model's baseQuery) when you need exact paging; the policy remains the rule that is enforced on every action.
 */
final class RowPolicy
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $abilities  Record abilities to check for every row, besides `view`.
     */
    public function __construct(
        private readonly PolicyAuthorizer $authorizer,
        private readonly string $modelClass,
        private readonly array $abilities,
    ) {}

    /** A RowPolicy for a definition, or null when the table has no policy. */
    /** @param  class-string<Model>  $modelClass */
    public static function for(ArchitectTableDefinition $def, string $modelClass): ?self
    {
        if ($def->policy === null) {
            return null;
        }

        $abilities = ['update', 'delete'];

        foreach ([...$def->rowActions, ...$def->customRowActions] as $action) {
            $ability = method_exists($action, 'getAbility') ? $action->getAbility() : null;

            if ($ability !== null) {
                $abilities[] = $ability;
            }
        }

        $authorizer = new PolicyAuthorizer($def->policy, $modelClass);
        $authorizer->ensureExists();

        return new self($authorizer, $modelClass, array_values(array_unique($abilities)));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: array<int, array<string, bool>>} the rows the user may view, and the abilities for each by id
     */
    public function apply(?Authenticatable $user, array $rows): array
    {
        $ids = array_values(array_filter(array_map(fn (array $row): int => (int) ($row['id'] ?? 0), $rows)));
        $models = $ids === [] ? [] : self::query($this->modelClass)->whereKey($ids)->get()->keyBy(fn (Model $model): int => (int) $model->getKey())->all();

        $visible = [];
        $abilities = [];

        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $model = $models[$id] ?? null;

            // A row that cannot be loaded cannot be judged, so it is not shown.
            if ($model === null || ! $this->authorizer->allows($user, 'view', $model)) {
                continue;
            }

            $visible[] = $row;

            foreach ($this->abilities as $ability) {
                $abilities[$id][$ability] = $this->authorizer->allows($user, $ability, $model);
            }
        }

        return [$visible, $abilities];
    }

    /** One record, archived ones included, or null. */
    public static function find(string $modelClass, int $id): ?Model
    {
        return self::query($modelClass)->whereKey($id)->first();
    }

    /** @return Builder<Model> */
    private static function query(string $modelClass): Builder
    {
        /** @var Builder<Model> $query */
        $query = $modelClass::query();

        // `withTrashed` is a builder macro, not a model method, so the scope is simply lifted (it is a no-op without soft deletes).
        return $query->withoutGlobalScope(SoftDeletingScope::class);
    }
}
