<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Treeview;

use Closure;
use Entelechy\Architect\Interactive\Support\ClosurePayload;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;

/**
 * A browsable tree of records that point at their parent through a self-referencing column (categories, an org chart,
 * a folder structure).
 *
 *   {{ Architect::treeview(Category::class)
 *       ->parentColumn('parent_id')
 *       ->label('name')
 *       ->onSelect(fn ($category) => redirect()->route('categories.show', $category)) }}
 *
 * All records in scope are loaded in one query and the tree is built in memory, so there is no lazy loading: scope large
 * tables down. A record whose parent is not in scope (or does not exist) is shown as a root. Records caught in a loop
 * (A under B under A) have no way in from a root and are not shown.
 *
 * Expanding, collapsing and keyboard navigation happen in the browser; only selecting a node calls the server.
 */
final class TreeviewBuilder implements Htmlable
{
    /** Nodes deeper than this are never shown, so a bad hierarchy cannot run away. */
    public const MAX_DEPTH = 50;

    private string $parentColumn = 'parent_id';

    private string|Closure $label = 'name';

    private string|Closure|null $icon = null;

    private string|Closure|null $badge = null;

    private bool $expandedByDefault = false;

    private ?Closure $onSelect = null;

    /** @var list<Closure> */
    private array $scopes = [];

    private ?string $orderColumn = null;

    private string $orderDirection = 'asc';

    private int|string|null $selected = null;

    private ?int $maxDepth = null;

    private bool $controls = false;

    private ?string $name = null;

    private string $ariaLabel;

    /** @var class-string<Model> */
    private readonly string $model;

    /** @param  class-string<Model>  $model */
    private function __construct(string $model)
    {
        if (! class_exists($model) || ! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Architect::treeview() needs an Eloquent model class, '{$model}' given.");
        }

        $this->model = $model;
        $this->ariaLabel = __('architect::architect.treeview_aria_label');
    }

    /** @param  class-string<Model>  $model */
    public static function make(string $model): self
    {
        return new self($model);
    }

    /** The column that holds the parent's key (null for a root). Default 'parent_id'. */
    public function parentColumn(string $column): self
    {
        self::assertIdentifier($column);

        $clone = clone $this;
        $clone->parentColumn = $column;

        return $clone;
    }

    /** What each node shows: an attribute name (default `name`) or a closure receiving the record. */
    public function label(string|Closure $label): self
    {
        $clone = clone $this;
        $clone->label = $label;

        return $clone;
    }

    /** A Font Awesome class per node (`'fas fa-folder'`), or a closure receiving the record and returning one or null. */
    public function icon(string|Closure|null $icon): self
    {
        $clone = clone $this;
        $clone->icon = $icon;

        return $clone;
    }

    /** Small text at the end of a node (a count, a status): an attribute name or a closure receiving the record. */
    public function badge(string|Closure|null $badge): self
    {
        $clone = clone $this;
        $clone->badge = $badge;

        return $clone;
    }

    /** Whether every branch starts open. Default false: only the top level shows. */
    public function expandedByDefault(bool $expanded = true): self
    {
        $clone = clone $this;
        $clone->expandedByDefault = $expanded;

        return $clone;
    }

    /**
     * Runs on the server when a node is chosen, with its record. Return a redirect to leave the page, for example
     * `fn ($category) => redirect()->route('categories.show', $category)`. A node can only be chosen if it is in scope.
     *
     * @param  Closure(Model): mixed  $callback
     */
    public function onSelect(Closure $callback): self
    {
        $clone = clone $this;
        $clone->onSelect = $callback;

        return $clone;
    }

    /**
     * Limits the tree to a subset of records. Called with the Eloquent query; several calls all apply.
     *
     * @param  Closure(Builder<Model>): mixed  $scope
     */
    public function scoped(Closure $scope): self
    {
        $clone = clone $this;
        $clone->scopes[] = $scope;

        return $clone;
    }

    /** The order of siblings. Default: by primary key. */
    public function orderBy(string $column, string $direction = 'asc'): self
    {
        self::assertIdentifier($column);

        if (! in_array(strtolower($direction), ['asc', 'desc'], true)) {
            throw new InvalidArgumentException("Order direction must be 'asc' or 'desc', '{$direction}' given.");
        }

        $clone = clone $this;
        $clone->orderColumn = $column;
        $clone->orderDirection = strtolower($direction);

        return $clone;
    }

    /** The node that starts selected. Its ancestors start open. */
    public function selected(int|string|null $key): self
    {
        $clone = clone $this;
        $clone->selected = $key;

        return $clone;
    }

    /** Shows at most this many levels (1 is the roots only); deeper records are left out. */
    public function maxDepth(?int $levels): self
    {
        if ($levels !== null && ($levels < 1 || $levels > self::MAX_DEPTH)) {
            throw new InvalidArgumentException('maxDepth must be between 1 and '.self::MAX_DEPTH.", {$levels} given.");
        }

        $clone = clone $this;
        $clone->maxDepth = $levels;

        return $clone;
    }

    /** Shows Expand all / Collapse all buttons above the tree. */
    public function controls(bool $controls = true): self
    {
        $clone = clone $this;
        $clone->controls = $controls;

        return $clone;
    }

    /** Sent with the `architect:treeview:select` event so a page with several trees can tell them apart. */
    public function name(?string $name): self
    {
        $clone = clone $this;
        $clone->name = $name;

        return $clone;
    }

    /** The accessible name of the tree for screen readers. */
    public function ariaLabel(string $label): self
    {
        $clone = clone $this;
        $clone->ariaLabel = $label;

        return $clone;
    }

    /**
     * The visible-order flat list of nodes (a parent, then its children, depth first).
     *
     * @return list<array{id: string, parent: ?string, depth: int, hasChildren: bool, expanded: bool, visible: bool, selected: bool, position: int, size: int, label: string, icon: ?string, badge: ?string}>
     */
    public function nodes(): array
    {
        $records = [];

        foreach ($this->orderedQuery()->get() as $record) {
            $records[(string) $record->getKey()] = $record;
        }

        $childrenOf = [];
        $parentOf = [];

        foreach ($records as $key => $record) {
            $id = (string) $key;
            $parent = $record->getAttribute($this->parentColumn);
            $parentKey = $parent === null || $parent === '' ? null : (string) $parent;

            // A parent we cannot see (out of scope, deleted) makes this record a root; a record that is its own parent is a loop.
            if ($parentKey !== null && ! isset($records[$parentKey])) {
                $parentKey = null;
            }

            $parentOf[$id] = $parentKey;
            $childrenOf[$parentKey ?? ''][] = $id;
        }

        $limit = min($this->maxDepth ?? self::MAX_DEPTH, self::MAX_DEPTH);
        $open = $this->openAncestors($parentOf);
        $nodes = [];
        $seen = [];

        $walk = function (array $ids, int $depth, bool $parentVisible) use (&$walk, &$nodes, &$seen, $records, $childrenOf, $parentOf, $limit, $open): void {
            $size = count($ids);

            foreach (array_values($ids) as $index => $id) {
                $id = (string) $id;

                if (isset($seen[$id])) {
                    continue;
                }

                $seen[$id] = true;
                $children = $depth + 1 < $limit ? ($childrenOf[$id] ?? []) : [];
                $hasChildren = $children !== [];
                $expanded = $hasChildren && ($this->expandedByDefault || isset($open[$id]));

                $nodes[] = [
                    'id' => $id,
                    'parent' => $parentOf[$id],
                    'depth' => $depth,
                    'hasChildren' => $hasChildren,
                    'expanded' => $expanded,
                    'visible' => $parentVisible,
                    'selected' => $this->selected !== null && (string) $this->selected === $id,
                    'position' => $index + 1,
                    'size' => $size,
                    'label' => $this->resolveText($this->label, $records[$id]) ?? $id,
                    'icon' => $this->icon === null ? null : $this->resolveText($this->icon, $records[$id]),
                    'badge' => $this->badge === null ? null : $this->resolveText($this->badge, $records[$id]),
                ];

                if ($hasChildren) {
                    $walk($children, $depth + 1, $parentVisible && $expanded);
                }
            }
        };

        $walk($childrenOf[''] ?? [], 0, true);

        return $nodes;
    }

    /**
     * Runs onSelect() for a node. Returns false when the node is not in scope (or does not exist), true otherwise;
     * $result receives what the callback returned (a redirect, usually).
     */
    public function select(int|string $id, mixed &$result = null): bool
    {
        $record = $this->scopedQuery()->whereKey($id)->first();

        if ($record === null) {
            return false;
        }

        $result = $this->onSelect === null ? null : ($this->onSelect)($record);

        return true;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getAriaLabel(): string
    {
        return $this->ariaLabel;
    }

    public function getParentColumn(): string
    {
        return $this->parentColumn;
    }

    public function hasSelectHandler(): bool
    {
        return $this->onSelect !== null;
    }

    public function hasControls(): bool
    {
        return $this->controls;
    }

    public function isExpandedByDefault(): bool
    {
        return $this->expandedByDefault;
    }

    public function render(): string
    {
        return Blade::render('<livewire:architect-treeview :payload="$payload" />', ['payload' => $this->toPayload()]);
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
            'parentColumn' => $this->parentColumn,
            'label' => $this->label,
            'icon' => $this->icon,
            'badge' => $this->badge,
            'expandedByDefault' => $this->expandedByDefault,
            'onSelect' => $this->onSelect,
            'scopes' => $this->scopes,
            'orderColumn' => $this->orderColumn,
            'orderDirection' => $this->orderDirection,
            'selected' => $this->selected,
            'maxDepth' => $this->maxDepth,
            'controls' => $this->controls,
            'name' => $this->name,
            'ariaLabel' => $this->ariaLabel,
        ]);
    }

    public static function fromPayload(string $payload): self
    {
        $data = ClosurePayload::decode($payload);

        $builder = self::make($data['model'])
            ->parentColumn($data['parentColumn'])
            ->label($data['label'])
            ->icon($data['icon'])
            ->badge($data['badge'])
            ->expandedByDefault($data['expandedByDefault'])
            ->selected($data['selected'])
            ->maxDepth($data['maxDepth'])
            ->controls($data['controls'])
            ->name($data['name'])
            ->ariaLabel($data['ariaLabel']);

        if ($data['orderColumn'] !== null) {
            $builder = $builder->orderBy($data['orderColumn'], $data['orderDirection']);
        }

        foreach ($data['scopes'] as $scope) {
            $builder = $builder->scoped($scope);
        }

        return $data['onSelect'] === null ? $builder : $builder->onSelect($data['onSelect']);
    }

    /**
     * Keys of every ancestor of the selected node: those start open even when the rest of the tree is closed.
     *
     * @param  array<string, ?string>  $parentOf
     * @return array<string, true>
     */
    private function openAncestors(array $parentOf): array
    {
        $open = [];

        if ($this->selected === null) {
            return $open;
        }

        $cursor = $parentOf[(string) $this->selected] ?? null;

        while ($cursor !== null && ! isset($open[$cursor])) {
            $open[$cursor] = true;
            $cursor = $parentOf[$cursor] ?? null;
        }

        return $open;
    }

    /** @return Builder<Model> */
    private function scopedQuery(): Builder
    {
        $query = (new $this->model)->newQuery();

        foreach ($this->scopes as $scope) {
            $scope($query);
        }

        return $query;
    }

    /** @return Builder<Model> */
    private function orderedQuery(): Builder
    {
        $query = $this->scopedQuery()->reorder();

        if ($this->orderColumn !== null) {
            $query->orderBy($this->orderColumn, $this->orderDirection === 'desc' ? 'desc' : 'asc');
        }

        return $query->orderBy($query->getModel()->getKeyName());
    }

    private function resolveText(string|Closure $source, Model $record): ?string
    {
        $value = $source instanceof Closure ? $source($record) : data_get($record, $source);

        return $value === null || $value === '' ? null : (string) $value;
    }

    private static function assertIdentifier(string $column): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidArgumentException("'{$column}' is not a valid column name.");
        }
    }
}
