<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Validation;

use Closure;
use Entelechy\Architect\Forms\Support\TreeSelection;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/** Values must name tree nodes and, for multiple selections, be in the strategy's canonical form. */
final class TreeSelectionValue implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /** @param Closure(Closure(string): mixed): array<int, array<string, mixed>> $tree */
    public function __construct(
        private readonly Closure $tree,
        private readonly bool $multiple,
        private readonly string $strategy,
        private readonly bool $selectableBranches,
    ) {}

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || $value === []) {
            return;
        }

        $get = fn (string $name): mixed => data_get($this->data, 'formData.'.$name, data_get($this->data, $name));
        $tree = new TreeSelection(($this->tree)($get));

        if (! $this->multiple) {
            if ((! is_string($value) && ! is_int($value)) || ! $tree->has((string) $value)
                || (! $tree->isLeaf((string) $value) && ! $this->selectableBranches)) {
                $fail(__('architect::architect.forms_tree_invalid'));
            }

            return;
        }

        if (! is_array($value) || ! array_is_list($value)) {
            $fail(__('architect::architect.forms_tree_invalid'));

            return;
        }

        $keys = [];
        foreach ($value as $key) {
            if ((! is_string($key) && ! is_int($key)) || ! $tree->has((string) $key)) {
                $fail(__('architect::architect.forms_tree_invalid'));

                return;
            }
            $keys[] = (string) $key;
        }

        $canonical = $tree->value($tree->selection($keys), $this->strategy);
        $sorted = $keys;
        sort($sorted);
        sort($canonical);
        if ($sorted !== $canonical) {
            $fail(__('architect::architect.forms_tree_strategy'));
        }
    }
}
