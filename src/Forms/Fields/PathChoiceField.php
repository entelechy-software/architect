<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Closure;
use Entelechy\Architect\Forms\Validation\PathChoice;
use InvalidArgumentException;

/**
 * Hierarchical path picker shown as one panel per level. A single path is stored as the list of node keys from
 * the root (['uk', 'england', 'leeds']); multiple() stores a list of such paths.
 *
 * Nodes: {key, label, description?, icon?, badge?, disabled?, children?, lazy?}. A node with `lazy: true` and no
 * `children` is loaded on demand from loadChildrenFrom()'s URL (`?parent=key&path[]=...`), which returns the same
 * node shape. The resolver passed alongside the URL is used for server validation, so submitted paths are never
 * trusted just because the browser loaded them. Search covers nodes that have been loaded.
 */
class PathChoiceField extends Field
{
    /** @var array<int, array<string, mixed>>|Closure(Closure(string): mixed): array<int, array<string, mixed>> */
    private array|Closure $tree = [];

    private bool $multiple = false;

    private ?int $maxPaths = null;

    private bool $searchable = false;

    private bool $selectableBranches = false;

    private ?string $childrenUrl = null;

    /** @var (Closure(string, list<string>): array<int, array<string, mixed>>)|null */
    private ?Closure $childrenResolver = null;

    private string $separator = ' / ';

    /** @param array<int, array<string, mixed>>|Closure(Closure(string): mixed): array<int, array<string, mixed>> $tree */
    public function tree(array|Closure $tree): static
    {
        $clone = clone $this;
        $clone->tree = $tree;

        return $clone;
    }

    public function multiple(bool $multiple = true): static
    {
        $clone = clone $this;
        $clone->multiple = $multiple;

        return $clone;
    }

    public function maxPaths(int $paths): static
    {
        if ($paths < 1) {
            throw new InvalidArgumentException('The maximum number of paths must be positive.');
        }

        $clone = clone $this;
        $clone->maxPaths = $paths;

        return $clone;
    }

    public function searchable(bool $searchable = true): static
    {
        $clone = clone $this;
        $clone->searchable = $searchable;

        return $clone;
    }

    public function selectableBranches(bool $selectable = true): static
    {
        $clone = clone $this;
        $clone->selectableBranches = $selectable;

        return $clone;
    }

    /** @param Closure(string, list<string>): array<int, array<string, mixed>> $resolver Receives the parent key and its full path. */
    public function loadChildrenFrom(string $url, Closure $resolver): static
    {
        if (trim($url) === '') {
            throw new InvalidArgumentException('A children URL must not be empty.');
        }

        $clone = clone $this;
        $clone->childrenUrl = $url;
        $clone->childrenResolver = $resolver;

        return $clone;
    }

    public function separator(string $separator): static
    {
        $clone = clone $this;
        $clone->separator = $separator;

        return $clone;
    }

    /** @return array<int, array<string, mixed>> */
    public function getTree(Closure $get): array
    {
        $tree = $this->tree instanceof Closure ? ($this->tree)($get) : $this->tree;
        $this->assertNodes($tree);

        return $tree;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    public function areBranchesSelectable(): bool
    {
        return $this->selectableBranches;
    }

    public function getChildrenUrl(): ?string
    {
        return $this->childrenUrl;
    }

    public function getSeparator(): string
    {
        return $this->separator;
    }

    /**
     * Labels for the currently stored paths, keyed by JSON-encoded key path, so a reloaded form can show lazily
     * loaded selections before their levels are opened.
     *
     * @return array<string, list<string>>
     */
    public function getSelectedLabels(mixed $value, Closure $get): array
    {
        $paths = $this->multiple ? (is_array($value) ? $value : []) : (is_array($value) && $value !== [] ? [$value] : []);
        $labels = [];

        foreach ($paths as $path) {
            if (! is_array($path)) {
                continue;
            }
            $level = $this->getTree($get);
            $names = [];
            $walked = [];
            foreach ($path as $key) {
                $node = collect($level)->first(fn ($candidate) => is_array($candidate) && (string) ($candidate['key'] ?? '') === (string) $key);
                if (! is_array($node)) {
                    $names = [];
                    break;
                }
                $names[] = (string) ($node['label'] ?? $key);
                $walked[] = (string) $key;
                $level = is_array($node['children'] ?? null) ? $node['children']
                    : ((($node['lazy'] ?? false) === true && $this->childrenResolver !== null) ? ($this->childrenResolver)((string) $key, $walked) : []);
            }
            if ($names !== []) {
                $labels[json_encode(array_map('strval', $path), JSON_THROW_ON_ERROR)] = $names;
            }
        }

        return $labels;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.path-choice';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'array';
        $rules[] = new PathChoice(
            fn (Closure $get): array => $this->getTree($get),
            $this->childrenResolver,
            $this->multiple,
            $this->selectableBranches,
            $this->maxPaths,
        );

        return $rules;
    }

    /** @param array<int, mixed> $nodes */
    private function assertNodes(array $nodes): void
    {
        $keys = [];
        foreach ($nodes as $node) {
            if (! is_array($node) || ! isset($node['key'], $node['label']) || (! is_string($node['key']) && ! is_int($node['key']))
                || (string) $node['key'] === '' || ! is_string($node['label']) || trim($node['label']) === '') {
                throw new InvalidArgumentException('Each path choice node requires a non-empty key and label.');
            }
            if (isset($keys[(string) $node['key']])) {
                throw new InvalidArgumentException('Path choice sibling keys must be unique.');
            }
            $keys[(string) $node['key']] = true;
            if (isset($node['children'])) {
                if (! is_array($node['children'])) {
                    throw new InvalidArgumentException('Path choice children must be an array.');
                }
                $this->assertNodes($node['children']);
            }
            if (($node['lazy'] ?? false) === true && ! isset($node['children']) && $this->childrenResolver === null) {
                throw new InvalidArgumentException('Lazy path choice nodes require loadChildrenFrom().');
            }
        }
    }
}
