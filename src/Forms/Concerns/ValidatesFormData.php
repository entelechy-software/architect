<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Concerns;

use Entelechy\Architect\Forms\Contracts\StructureItem;
use Entelechy\Architect\Forms\FieldAccess;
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
            if (FieldAccess::isDenied($field) || $field->isHidden($get) || $field->isDisabled($get)) {
                continue;
            }

            $rules["formData.{$field->getName()}"] = $field->getRules();
        }

        return $rules;
    }
}
