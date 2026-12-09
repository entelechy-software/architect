<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Closure;
use Entelechy\Architect\Forms\Contracts\LocksSubmittedValue;
use Entelechy\Architect\Forms\Support\TreeSelection;
use Entelechy\Architect\Forms\Validation\TreeSelectionValue;
use InvalidArgumentException;

/**
 * Hierarchical selection shown as an accessible tree. By default the value is one node key (a leaf, or a branch
 * with selectableBranches()). multiple() stores a list of keys chosen by selectionStrategy():
 * `child` (default, leaves only), `parent` (the highest fully selected nodes) or `all` (every fully selected node).
 *
 * Tree shape: array<int, array{key: string|int, label: string, disabled?: bool, children?: array}>. Disabled
 * nodes and their descendants are locked: inside a form engine they keep the state they had when it mounted.
 */
class TreeSelectField extends Field implements LocksSubmittedValue
{
    /** @var array<int, array<string, mixed>>|Closure(Closure(string): mixed): array<int, array<string, mixed>> */
    private array|Closure $tree = [];

    private bool $selectableBranches = false;

    private bool $multiple = false;

    private string $strategy = 'child';

    private bool $searchable = false;

    /** @param  array<int, array<string, mixed>>|Closure(Closure(string): mixed): array<int, array<string, mixed>>  $tree */
    public function tree(array|Closure $tree): static
    {
        $clone = clone $this;
        $clone->tree = $tree;

        return $clone;
    }

    public function selectableBranches(bool $selectable = true): static
    {
        $clone = clone $this;
        $clone->selectableBranches = $selectable;

        return $clone;
    }

    public function multiple(bool $multiple = true): static
    {
        $clone = clone $this;
        $clone->multiple = $multiple;

        return $clone;
    }

    public function selectionStrategy(string $strategy): static
    {
        if (! in_array($strategy, TreeSelection::STRATEGIES, true)) {
            throw new InvalidArgumentException('Tree selection strategy must be child, parent or all.');
        }

        $clone = clone $this;
        $clone->strategy = $strategy;

        return $clone;
    }

    public function searchable(bool $searchable = true): static
    {
        $clone = clone $this;
        $clone->searchable = $searchable;

        return $clone;
    }

    /** @return array<int, array<string, mixed>> */
    public function getTree(Closure $get): array
    {
        return $this->tree instanceof Closure ? ($this->tree)($get) : $this->tree;
    }

    public function areBranchesSelectable(): bool
    {
        return $this->selectableBranches;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    public function getSelectionStrategy(): string
    {
        return $this->strategy;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.tree-select';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = $this->multiple ? 'array' : 'string';
        $rules[] = new TreeSelectionValue(fn (Closure $get): array => $this->getTree($get), $this->multiple, $this->strategy, $this->selectableBranches);

        return $rules;
    }

    public function lockSubmittedValue(mixed $submitted, mixed $original, Closure $get): mixed
    {
        $tree = new TreeSelection($this->getTree($get));

        if (! $this->multiple) {
            $touchesLocked = fn (mixed $key): bool => (is_string($key) || is_int($key)) && $tree->isDisabled((string) $key);

            return $touchesLocked($submitted) || $touchesLocked($original) ? $original : $submitted;
        }

        $toKeys = static fn (mixed $value): array => is_array($value)
            ? array_values(array_map('strval', array_filter($value, static fn (mixed $key): bool => is_string($key) || is_int($key))))
            : [];
        $keys = $toKeys($submitted);
        if (! is_array($submitted) || count($keys) !== count($submitted) || array_filter($keys, fn (string $key): bool => ! $tree->has($key)) !== []) {
            return $submitted;
        }

        $selected = $tree->selection($keys);
        $before = $tree->selection(array_values(array_filter($toKeys($original), fn (string $key): bool => $tree->has($key))));
        $changed = false;
        foreach (array_keys($selected + $before) as $leaf) {
            if ($tree->isDisabled($leaf) && isset($selected[$leaf]) !== isset($before[$leaf])) {
                $changed = true;
                if (isset($before[$leaf])) {
                    $selected[$leaf] = true;
                } else {
                    unset($selected[$leaf]);
                }
            }
        }

        if (! $changed) {
            return $submitted;
        }

        return $tree->value($selected, $this->strategy);
    }
}
