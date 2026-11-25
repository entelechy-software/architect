<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Entelechy\Architect\Forms\Contracts\ArchitectField;
use Entelechy\Architect\Forms\Contracts\StructureItem;

/**
 * Repeatable group of fields — add/remove/reorder rows of structured data.
 */
class Repeater extends Field
{
    /** @var array<int, StructureItem> */
    private array $structure = [];

    private ?int $minItems = null;

    private ?int $maxItems = null;

    private string $addButtonLabel = 'Add item';

    /** @param  array<int, StructureItem>  $items */
    public function structure(array $items): static
    {
        $clone = clone $this;
        $clone->structure = $items;

        return $clone;
    }

    public function minItems(int $min): static
    {
        $clone = clone $this;
        $clone->minItems = $min;

        return $clone;
    }

    public function maxItems(int $max): static
    {
        $clone = clone $this;
        $clone->maxItems = $max;

        return $clone;
    }

    public function addButtonLabel(string $label): static
    {
        $clone = clone $this;
        $clone->addButtonLabel = $label;

        return $clone;
    }

    /** @return array<int, StructureItem> */
    public function getStructure(): array
    {
        return $this->structure;
    }

    /**
     * Starting value for each named sub-field, used for new rows so a row is never an empty map
     * (which Livewire round-trips as an empty array, losing anything typed into it).
     *
     * @return array<string, mixed>
     */
    public function getRowDefaults(): array
    {
        $defaults = [];

        foreach ($this->structure as $item) {
            if ($item instanceof ArchitectField) {
                $defaults[$item->getName()] = $item->getDefault() ?? self::emptyRowValue($item);
            }
        }

        return $defaults;
    }

    public function getMinItems(): ?int
    {
        return $this->minItems;
    }

    public function getMaxItems(): ?int
    {
        return $this->maxItems;
    }

    public function getAddButtonLabel(): string
    {
        return $this->addButtonLabel;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.repeater';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'array';

        if ($this->minItems !== null) {
            $rules[] = "min:{$this->minItems}";
        }

        if ($this->maxItems !== null) {
            $rules[] = "max:{$this->maxItems}";
        }

        return $rules;
    }

    /** What a blank row holds for a sub-field: an empty list, `false` or `null`, matching the control used. */
    private static function emptyRowValue(ArchitectField $field): mixed
    {
        return match (true) {
            $field instanceof self, $field instanceof MultiSelectField, $field instanceof CheckboxList, $field instanceof TagsInput => [],
            $field instanceof CheckboxField, $field instanceof Toggle => false,
            default => null,
        };
    }
}
