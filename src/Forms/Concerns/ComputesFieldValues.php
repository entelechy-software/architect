<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Concerns;

use Entelechy\Architect\Forms\Contracts\StructureItem;
use Entelechy\Architect\Forms\FieldAccess;
use Entelechy\Architect\Forms\Fields\Field;

/**
 * Keeps fields declared with Field::computedFrom() up to date in $this->formData.
 *
 * Runs on mount, on every render and after sanitising on submit, so a computed value is always the
 * server's own calculation and a forged value from the browser never survives. Requires FlattensStructure.
 */
trait ComputesFieldValues
{
    /**
     * @param  array<int, StructureItem>  $structure
     */
    protected function recomputeFields(array $structure): void
    {
        $computed = $this->computedFields($structure);

        if ($computed === []) {
            return;
        }

        // Computed fields may depend on each other; repeat until nothing changes. The pass limit stops a
        // circular definition from looping forever.
        for ($pass = 0; $pass <= count($computed); $pass++) {
            $changed = false;

            foreach ($computed as $field) {
                $name = $field->getName();
                $value = $field->computeValue($this->formData);

                if (! array_key_exists($name, $this->formData) || $this->formData[$name] !== $value) {
                    $this->formData[$name] = $value;
                    $changed = true;
                }
            }

            if (! $changed) {
                return;
            }
        }
    }

    /**
     * Every field name a computed field depends on, so the browser knows which changes need a refresh.
     *
     * @param  array<int, StructureItem>  $structure
     * @return array<int, string>
     */
    protected function computedDependencyNames(array $structure): array
    {
        $names = [];

        foreach ($this->computedFields($structure) as $field) {
            array_push($names, ...$field->getComputedDependencies());
        }

        return array_values(array_unique($names));
    }

    /**
     * @param  array<int, StructureItem>  $structure
     * @return array<int, Field>
     */
    private function computedFields(array $structure): array
    {
        return array_values(array_filter(
            $this->flattenFields($structure),
            fn (object $field): bool => $field instanceof Field && $field->isComputed() && ! FieldAccess::isDenied($field),
        ));
    }
}
