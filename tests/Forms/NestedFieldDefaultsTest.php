<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Facades\Architect;
use Entelechy\Architect\Forms\Fields\DiffMergeField;
use Entelechy\Architect\Forms\Fields\MatrixInputField;
use Entelechy\Architect\Forms\Fields\PermissionMatrixField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

/**
 * Livewire's client cannot assign formData.field.part when formData.field is null, so every
 * control that binds nested paths must start from an array. This guards the whole registry.
 */
class NestedFieldDefaultsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        view()->share('errors', new ViewErrorBag);
    }

    public function test_every_control_binding_nested_paths_starts_from_an_array(): void
    {
        $checked = 0;

        foreach (Architect::controls()->all() as $key => $control) {
            $field = $control->fieldClass()::make('audit_x');
            $field = match (true) {
                $field instanceof MatrixInputField => $field->rows(['row'])->columns(['col']),
                $field instanceof PermissionMatrixField => $field->resources(['resource'])->actions(['view']),
                $field instanceof DiffMergeField => $field->current(['title' => 'Old'])->incoming(['title' => 'New']),
                default => $field,
            };

            try {
                $html = (string) view($field->getViewName(), ['field' => $field, 'get' => fn (): mixed => null]);
            } catch (\Throwable) {
                continue;
            }

            if (preg_match('/formData\.audit_x\.\w+/', $html) !== 1) {
                continue;
            }

            $checked++;
            $this->assertIsArray($field->getDefault(), "Control [{$key}] binds nested paths but starts as ".get_debug_type($field->getDefault()).'.');
        }

        // Recurrence, API request, role, dependency, matrix, permission matrix and diff/merge.
        $this->assertGreaterThanOrEqual(7, $checked, 'Expected the nested-path controls to be detected.');
    }
}
