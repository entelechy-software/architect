<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Concerns;

use Entelechy\Architect\Forms\Contracts\StructureItem;
use Entelechy\Architect\Forms\FieldAccess;
use Entelechy\Architect\Forms\Fields\Field;
use Entelechy\Architect\Forms\Fields\Repeater;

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
        $repeaters = $this->repeatersWithComputedRows($structure);

        if ($computed === [] && $repeaters === []) {
            return;
        }

        // Computed fields may depend on each other (and on computed row values); repeat until nothing
        // changes. The pass limit stops a circular definition from looping forever.
        for ($pass = 0; $pass <= count($computed) + count($repeaters) + 1; $pass++) {
            $before = $this->formData;

            foreach ($repeaters as $repeater) {
                $rows = $this->formData[$repeater->getName()] ?? null;

                if (is_array($rows)) {
                    $this->formData[$repeater->getName()] = $this->recomputeRows($repeater->getStructure(), $rows);
                }
            }

            foreach ($computed as $field) {
                $this->formData[$field->getName()] = $field->computeValue($this->formData);
            }

            if ($this->formData === $before) {
                return;
            }
        }
    }

    /**
     * Fills the computed sub-fields of each row of a Repeater, from the other values in the same row.
     *
     * @param  array<int, StructureItem>  $structure
     * @param  array<int|string, mixed>  $rows
     * @return array<int|string, mixed>
     */
    private function recomputeRows(array $structure, array $rows): array
    {
        $computed = $this->computedFields($structure);
        $nested = $this->repeatersWithComputedRows($structure);

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            for ($pass = 0; $pass <= count($computed); $pass++) {
                $before = $row;

                foreach ($computed as $field) {
                    $row[$field->getName()] = $field->computeValue($row);
                }

                if ($row === $before) {
                    break;
                }
            }

            foreach ($nested as $repeater) {
                if (isset($row[$repeater->getName()]) && is_array($row[$repeater->getName()])) {
                    $row[$repeater->getName()] = $this->recomputeRows($repeater->getStructure(), $row[$repeater->getName()]);
                }
            }

            $rows[$index] = $row;
        }

        return $rows;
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

        // A repeater whose rows hold computed fields must refresh whenever its rows change.
        foreach ($this->repeatersWithComputedRows($structure) as $repeater) {
            $names[] = $repeater->getName();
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

    /**
     * Repeaters (directly in the structure, not denied) that have a computed sub-field at any depth.
     *
     * @param  array<int, StructureItem>  $structure
     * @return array<int, Repeater>
     */
    private function repeatersWithComputedRows(array $structure): array
    {
        return array_values(array_filter(
            $this->flattenFields($structure),
            fn (object $field): bool => $field instanceof Repeater && ! FieldAccess::isDenied($field) && $this->hasComputedField($field->getStructure()),
        ));
    }

    /**
     * @param  array<int, StructureItem>  $structure
     */
    private function hasComputedField(array $structure): bool
    {
        foreach ($this->flattenFields($structure) as $field) {
            if ($field instanceof Field && $field->isComputed()) {
                return true;
            }

            if ($field instanceof Repeater && $this->hasComputedField($field->getStructure())) {
                return true;
            }
        }

        return false;
    }
}
