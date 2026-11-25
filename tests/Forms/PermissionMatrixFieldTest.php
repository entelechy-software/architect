<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\PermissionMatrixField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

class PermissionMatrixFieldTest extends TestCase
{
    public function test_value_starts_as_an_empty_map_so_nested_keys_can_be_set(): void
    {
        $this->assertSame([], PermissionMatrixField::make('grid')->getDefault());
        $this->assertSame(['events' => ['view' => true]], PermissionMatrixField::make('grid')->default(['events' => ['view' => true]])->getDefault());
    }

    public function test_one_checkbox_renders_per_resource_and_action(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = PermissionMatrixField::make('grid')->resources(['events', 'members'])->actions(['view', 'edit', 'delete']);

        $html = (string) $this->view($field->getViewName(), ['field' => $field]);

        $this->assertSame(6, substr_count($html, 'type="checkbox"'));
        $this->assertStringContainsString('wire:model="formData.grid.events.view"', $html);
        $this->assertStringContainsString('wire:model="formData.grid.members.delete"', $html);
    }
}
