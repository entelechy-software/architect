<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Support;

use InvalidArgumentException;

/**
 * Server counterpart of architectTreeSelect.js. A multiple selection is a set of leaf keys, converted to stored
 * keys by strategy: `child` (leaves), `parent` (highest fully selected nodes) or `all` (every fully selected node).
 */
final class TreeSelection
{
    public const STRATEGIES = ['child', 'parent', 'all'];

    /** @var array<string, array{key: string, label: string, disabled: bool, children: list<string>, parent: string|null}> */
    private array $nodes = [];

    /** @var list<string> */
    private array $roots = [];

    /** @param array<int, mixed> $tree */
    public function __construct(array $tree)
    {
        $this->roots = $this->add($tree, null, false);
    }

    public function has(string $key): bool
    {
        return isset($this->nodes[$key]);
    }

    public function isLeaf(string $key): bool
    {
        return isset($this->nodes[$key]) && $this->nodes[$key]['children'] === [];
    }

    public function isDisabled(string $key): bool
    {
        return $this->nodes[$key]['disabled'] ?? false;
    }

    /** @return list<string> */
    public function leaves(string $key): array
    {
        if (! isset($this->nodes[$key])) {
            return [];
        }
        if ($this->nodes[$key]['children'] === []) {
            return [$key];
        }

        return array_merge(...array_map(fn (string $child): array => $this->leaves($child), $this->nodes[$key]['children']));
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, true>
     */
    public function selection(array $keys): array
    {
        $selected = [];
        foreach ($keys as $key) {
            foreach ($this->leaves((string) $key) as $leaf) {
                $selected[$leaf] = true;
            }
        }

        return $selected;
    }

    /**
     * @param  array<string, true>  $selected
     * @return list<string>
     */
    public function value(array $selected, string $strategy): array
    {
        if (! in_array($strategy, self::STRATEGIES, true)) {
            throw new InvalidArgumentException('Tree selection strategy must be child, parent or all.');
        }

        $keys = [];
        $visit = function (array $children) use (&$visit, &$keys, $selected, $strategy): void {
            foreach ($children as $key) {
                $leaves = $this->leaves($key);
                $count = count(array_filter($leaves, fn (string $leaf): bool => isset($selected[$leaf])));
                if ($count === 0) {
                    continue;
                }
                $leaf = $this->nodes[$key]['children'] === [];
                if ($count === count($leaves)) {
                    if ($strategy !== 'child' || $leaf) {
                        $keys[] = $key;
                    }
                    if ($strategy === 'parent') {
                        continue;
                    }
                }
                $visit($this->nodes[$key]['children']);
            }
        };
        $visit($this->roots);

        return $keys;
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @return list<string>
     */
    private function add(array $nodes, ?string $parent, bool $disabled): array
    {
        $keys = [];
        foreach ($nodes as $node) {
            if (! is_array($node) || ! isset($node['key'], $node['label']) || (! is_string($node['key']) && ! is_int($node['key'])) || (string) $node['key'] === '') {
                throw new InvalidArgumentException('Each tree node requires a non-empty key and label.');
            }
            $key = (string) $node['key'];
            if (isset($this->nodes[$key])) {
                throw new InvalidArgumentException("Tree keys must be unique; '{$key}' appears more than once.");
            }
            $locked = $disabled || ($node['disabled'] ?? false) === true;
            $this->nodes[$key] = ['key' => $key, 'label' => (string) $node['label'], 'disabled' => $locked, 'children' => [], 'parent' => $parent];
            $children = $node['children'] ?? [];
            if (! is_array($children)) {
                throw new InvalidArgumentException('Tree children must be an array.');
            }
            $this->nodes[$key]['children'] = $this->add($children, $key, $locked);
            $keys[] = $key;
        }

        return $keys;
    }
}
