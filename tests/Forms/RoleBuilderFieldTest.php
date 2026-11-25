<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\RoleBuilderField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

class RoleBuilderFieldTest extends TestCase
{
    public function test_value_starts_with_every_part_present_so_nested_keys_can_be_set(): void
    {
        $this->assertSame(
            ['permissions' => [], 'inherits_from' => null, 'scope' => null, 'exceptions' => []],
            RoleBuilderField::make('role')->getDefault(),
        );
    }

    public function test_a_partial_default_is_merged_over_the_empty_parts(): void
    {
        $default = RoleBuilderField::make('role')->default(['permissions' => ['events.create'], 'scope' => 'team'])->getDefault();

        $this->assertSame(['events.create'], $default['permissions']);
        $this->assertSame('team', $default['scope']);
        $this->assertSame([], $default['exceptions']);
        $this->assertNull($default['inherits_from']);
    }

    public function test_every_control_is_labelled_and_bound_to_its_part_of_the_role(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = RoleBuilderField::make('role')
            ->availablePermissions(['events.create', 'events.delete'])
            ->availableRolesToInheritFrom(['editor']);

        $html = (string) $this->view($field->getViewName(), ['field' => $field]);

        foreach (['permissions', 'inherits_from', 'scope'] as $part) {
            $this->assertStringContainsString("wire:model=\"formData.role.{$part}\"", $html);
        }
        $this->assertStringContainsString("wireField: 'formData.role.exceptions'", $html);
        foreach (['field-role"', 'field-role-inherits"', 'field-role-scope"', 'field-role-exceptions"'] as $id) {
            $this->assertStringContainsString('for="'.$id, $html);
            $this->assertStringContainsString('id="'.$id, $html);
        }
        $this->assertStringContainsString('events.delete', $html);
        $this->assertStringContainsString('editor', $html);
    }
}
