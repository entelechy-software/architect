<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Concerns;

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
}
