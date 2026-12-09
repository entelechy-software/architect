<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Closure;
use Entelechy\Architect\Forms\Contracts\LocksSubmittedValue;
use Entelechy\Architect\Forms\Fields\Concerns\HasOptions;
use Entelechy\Architect\Forms\Validation\DistinctList;
use Entelechy\Architect\Forms\Validation\Rule;
use InvalidArgumentException;

/**
 * Transfer-list (dual listbox) selection. Items move between an available and a selected pane by button,
 * double-click or keyboard; each pane can be searched and renders pageSize() items at a time. The value is the
 * array of selected keys in the order they were added. Disabled options are locked in the pane they start in:
 * inside a form engine they keep the state they had when it mounted.
 */
class DualListboxField extends Field implements LocksSubmittedValue
{
    use HasOptions;

    private ?string $availableLabel = null;

    private ?string $selectedLabel = null;

    /** @var array<string|int, string> */
    private array $descriptions = [];

    /** @var list<string|int> */
    private array $disabledOptions = [];

    private bool $searchable = true;

    private int $pageSize = 50;

    public function availableLabel(string $label): static
    {
        $clone = clone $this;
        $clone->availableLabel = $label;

        return $clone;
    }

    public function selectedLabel(string $label): static
    {
        $clone = clone $this;
        $clone->selectedLabel = $label;

        return $clone;
    }

    /** @param array<string|int, string> $descriptions key => supporting text */
    public function descriptions(array $descriptions): static
    {
        $clone = clone $this;
        $clone->descriptions = $descriptions;

        return $clone;
    }

    /** @param array<array-key, string|int> $keys */
    public function disableOptions(array $keys): static
    {
        $clone = clone $this;
        $clone->disabledOptions = array_values($keys);

        return $clone;
    }

    public function searchable(bool $searchable = true): static
    {
        $clone = clone $this;
        $clone->searchable = $searchable;

        return $clone;
    }

    public function pageSize(int $size): static
    {
        if ($size < 1 || $size > 1000) {
            throw new InvalidArgumentException('The page size must be between 1 and 1000.');
        }

        $clone = clone $this;
        $clone->pageSize = $size;

        return $clone;
    }

    public function getAvailableLabel(): string
    {
        return $this->availableLabel ?? __('architect::architect.dual_listbox_available');
    }

    public function getSelectedLabel(): string
    {
        return $this->selectedLabel ?? __('architect::architect.dual_listbox_selected');
    }

    /** @return array<string|int, string> */
    public function getDescriptions(): array
    {
        return $this->descriptions;
    }

    /** @return list<string|int> */
    public function getDisabledOptions(): array
    {
        return $this->disabledOptions;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    public function getPageSize(): int
    {
        return $this->pageSize;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.dual-listbox';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'array';
        $rules[] = new DistinctList;

        if (! ($this->options instanceof Closure) && $this->options !== []) {
            $rules[] = 'in:'.Rule::valueList(array_keys($this->options));
        }

        return $rules;
    }

    public function lockSubmittedValue(mixed $submitted, mixed $original, Closure $get): mixed
    {
        if (! is_array($submitted) || $this->disabledOptions === []) {
            return $submitted;
        }

        $locked = array_map('strval', $this->disabledOptions);
        $before = is_array($original) ? array_map('strval', array_filter($original, 'is_scalar')) : [];
        $kept = array_values(array_filter($submitted, static fn (mixed $key): bool => ! is_scalar($key) || ! in_array((string) $key, $locked, true) || in_array((string) $key, $before, true)));

        foreach ($before as $key) {
            if (in_array($key, $locked, true) && ! in_array($key, array_map(static fn (mixed $item): string => is_scalar($item) ? (string) $item : '', $kept), true)) {
                $kept[] = $key;
            }
        }

        return $kept;
    }
}
