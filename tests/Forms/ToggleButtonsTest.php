<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\ToggleButtons;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

class ToggleButtonsTest extends TestCase
{
    public function test_group_and_options_have_accessible_selection_markup(): void
    {
        view()->share('errors', new ViewErrorBag);

        foreach ([false, true] as $multiple) {
            $field = ToggleButtons::make('view')->label('View')->options(['list' => 'List', "it's-grid" => 'Grid'])->multiple($multiple);

            $this->view($field->getViewName(), ['field' => $field, 'get' => fn (string $key): mixed => null])
                ->assertSee('role="group" aria-labelledby="field-view-label"', false)
                ->assertSee('id="field-view-label"', false)
                ->assertSee(':aria-pressed=', false)
                ->assertSee($multiple ? 'multi: true' : 'multi: false', false)
                ->assertSee('List')
                ->assertSee('Grid')
                ->assertSee('it\u0027s-grid', false);
        }
    }
}
