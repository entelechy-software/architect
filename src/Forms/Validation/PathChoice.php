<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Validation;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates PathChoiceField values against the server's tree, walking each key from the root. Lazily loaded
 * levels are resolved with the host's resolver rather than trusting anything the browser loaded.
 */
final class PathChoice implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @param  Closure(Closure(string): mixed): array<int, array<string, mixed>>  $roots
     * @param  (Closure(string, list<string>): array<int, array<string, mixed>>)|null  $children
     */
    public function __construct(
        private readonly Closure $roots,
        private readonly ?Closure $children,
        private readonly bool $multiple,
        private readonly bool $selectableBranches,
        private readonly ?int $maxPaths,
    ) {}

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === []) {
            return;
        }

        $paths = $this->multiple ? $value : [$value];
        if (! is_array($paths) || ! array_is_list($paths) || ($this->multiple && $this->maxPaths !== null && count($paths) > $this->maxPaths)) {
            $fail(__('architect::architect.forms_path_invalid'));

            return;
        }

        $get = fn (string $name): mixed => data_get($this->data, 'formData.'.$name, data_get($this->data, $name));
        $roots = ($this->roots)($get);
        $seen = [];

        foreach ($paths as $path) {
            if (! $this->isValidPath($path, $roots)) {
                $fail(__('architect::architect.forms_path_invalid'));

                return;
            }
            $id = json_encode(array_map('strval', $path), JSON_THROW_ON_ERROR);
            if (isset($seen[$id])) {
                $fail(__('architect::architect.forms_path_invalid'));

                return;
            }
            $seen[$id] = true;
        }
    }

    /** @param array<int, mixed> $level Host-supplied nodes, so each entry is checked. */
    private function isValidPath(mixed $path, array $level): bool
    {
        if (! is_array($path) || ! array_is_list($path) || $path === [] || count($path) > 32) {
            return false;
        }

        $walked = [];
        foreach ($path as $index => $key) {
            if ((! is_string($key) && ! is_int($key)) || (string) $key === '') {
                return false;
            }

            $node = null;
            foreach ($level as $candidate) {
                if (is_array($candidate) && isset($candidate['key']) && (string) $candidate['key'] === (string) $key) {
                    $node = $candidate;
                    break;
                }
            }
            if ($node === null || ($node['disabled'] ?? false) === true) {
                return false;
            }

            $walked[] = (string) $key;
            $level = $this->childrenOf($node, $walked);
            $isBranch = $level !== [] || (($node['lazy'] ?? false) === true && ! array_key_exists('children', $node));

            if ($index === count($path) - 1 && $isBranch && ! $this->selectableBranches) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<string>  $path
     * @return array<int, array<string, mixed>>
     */
    private function childrenOf(array $node, array $path): array
    {
        if (isset($node['children']) && is_array($node['children'])) {
            return $node['children'];
        }

        if (($node['lazy'] ?? false) === true && $this->children !== null) {
            return ($this->children)((string) $node['key'], $path);
        }

        return [];
    }
}
