<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Concerns;

use Entelechy\Architect\Forms\Contracts\ArchitectField;
use Entelechy\Architect\Forms\Contracts\StructureItem;
use Entelechy\Architect\Forms\FieldAccess;
use Entelechy\Architect\Forms\Fields\Builder;
use Entelechy\Architect\Forms\Fields\Repeater;
use Entelechy\Architect\Forms\Validation\Rule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Validation plumbing shared by FormEngine and WizardEngine.
 *
 * Fields are validated under `formData.{name}` paths, so Laravel resolves dependent-field
 * references (after:start_date, same:password, required_if:is_scheduled,true, ...) against the
 * component's data, not the form's. Exposing each field under its bare name as well makes the
 * documented `Rule::after('start_date')` style work; `formData.`-prefixed references keep working.
 */
trait ValidatesFormData
{
    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    protected function getDataForValidation($rules)
    {
        $data = parent::getDataForValidation($rules);

        return [...$data, ...Arr::except($this->formData, ['formData'])];
    }

    /**
     * Maps each field (as `formData.{name}` and, for cross-field references, `{name}`) to its label so errors read "The Full Name field is
     * required" instead of "The form data.full name field is required".
     *
     * @param  array<int, StructureItem>  $structure
     * @return array<string, string>
     */
    protected function validationLabels(array $structure): array
    {
        $labels = [];

        foreach ($this->flattenFields($structure) as $field) {
            $labels["formData.{$field->getName()}"] = $field->getLabel();
            $labels[$field->getName()] = $field->getLabel();

            foreach ($this->nestedFields($field, "formData.{$field->getName()}") as $nested) {
                $labels[$nested['path']] = $nested['label'];
            }
        }

        return $labels;
    }

    /**
     * Rules for the fields the user can actually fill in. Hidden, disabled and permission-denied
     * fields are skipped: their submitted value is discarded or reverted by the sanitiser, so a
     * `required` rule on them would block submission with an error the user cannot see or fix.
     *
     * @param  array<int, StructureItem>  $structure
     * @return array<string, array<int, string|ValidationRule>>
     */
    protected function rulesForStructure(array $structure): array
    {
        $get = fn (string $field): mixed => data_get($this->formData, $field);
        $rules = [];

        foreach ($this->flattenFields($structure) as $field) {
            if (FieldAccess::isDenied($field) || $field->isHidden($get) || $field->isDisabled($get) || self::isReadOnlyField($field, $get)) {
                continue;
            }

            $rules["formData.{$field->getName()}"] = $field->getRules();

            foreach ($this->nestedFields($field, "formData.{$field->getName()}") as $nested) {
                $rules[$nested['path']] = $nested['rules'];
            }
        }

        return $rules;
    }

    /**
     * The row fields inside a Repeater, Builder or BlockEditor, as wildcard paths
     * (`formData.items.*.price`), recursing into nested repeaters. Builder rows are checked
     * against their own block only: `exclude_unless` drops a block's rules for rows of another
     * type, and the row's `__type` itself must name a declared block.
     *
     * @return array<int, array{path: string, label: string, rules: array<int, mixed>}>
     */
    protected function nestedFields(ArchitectField $field, string $path): array
    {
        $rowPath = "{$path}.*";

        if ($field instanceof Repeater) {
            return [
                ['path' => $rowPath, 'label' => $field->getLabel(), 'rules' => ['array']],
                ...$this->rowFields($field->getStructure(), $rowPath, $field->getLabel(), null),
            ];
        }

        if ($field instanceof Builder) {
            $blockNames = array_map(static fn ($block): string => $block->getName(), $field->getBlocks());

            $entries = [
                ['path' => $rowPath, 'label' => $field->getLabel(), 'rules' => ['array']],
                ['path' => "{$rowPath}.__type", 'label' => $field->getLabel().' block type', 'rules' => ['required', 'string', 'in:'.Rule::valueList($blockNames)]],
            ];

            foreach ($field->getBlocks() as $block) {
                $guard = "exclude_unless:{$rowPath}.__type,".Rule::valueList([$block->getName()]);
                $entries = [...$entries, ...$this->rowFields($block->getStructure(), $rowPath, $field->getLabel(), $guard)];
            }

            return $entries;
        }

        if (method_exists($field, 'getItemRules') && ($itemRules = $field->getItemRules()) !== []) {
            return [['path' => $rowPath, 'label' => $field->getLabel().' (file '.$this->positionToken($rowPath).')', 'rules' => $itemRules]];
        }

        return [];
    }

    /**
     * @param  array<int, StructureItem>  $structure
     * @return array<int, array{path: string, label: string, rules: array<int, mixed>}>
     */
    private function rowFields(array $structure, string $rowPath, string $owner, ?string $guard): array
    {
        $entries = [];

        foreach ($this->flattenFields($structure) as $sub) {
            if (FieldAccess::isDenied($sub)) {
                continue;
            }

            $subPath = "{$rowPath}.{$sub->getName()}";
            $rules = $sub->getRules();

            if ($guard !== null) {
                array_unshift($rules, $guard);
            }

            $entries[] = ['path' => $subPath, 'label' => $sub->getLabel()." ({$owner} row ".$this->positionToken($rowPath).')', 'rules' => $rules];

            foreach ($this->nestedFields($sub, $subPath) as $deeper) {
                if ($guard !== null) {
                    $deeper['rules'] = [$guard, ...$deeper['rules']];
                }

                $entries[] = $deeper;
            }
        }

        return $entries;
    }

    /**
     * The Laravel message placeholder for the innermost wildcard in a path: `:position` for the first
     * level, `:second-position` for a repeater nested one level down, and so on.
     */
    private function positionToken(string $path): string
    {
        $depth = substr_count($path, '*');
        $prefix = [1 => '', 2 => 'second-', 3 => 'third-', 4 => 'fourth-', 5 => 'fifth-', 6 => 'sixth-', 7 => 'seventh-', 8 => 'eighth-', 9 => 'ninth-'][$depth] ?? '';

        return ':'.$prefix.'position';
    }

    /** Read-only is a Field feature rather than part of the ArchitectField contract, so custom fields may lack it. */
    private static function isReadOnlyField(ArchitectField $field, \Closure $get): bool
    {
        return method_exists($field, 'isReadOnly') && $field->isReadOnly($get);
    }
}
