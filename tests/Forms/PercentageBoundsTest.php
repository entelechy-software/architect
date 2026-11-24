<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\PercentageField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;

class PercentageBoundsTest extends TestCase
{
    public function test_bounds_are_enforced_server_side_even_without_javascript(): void
    {
        $field = PercentageField::make('completion')->min(10)->max(80)->decimals(1);

        foreach ([9, 80.1, 1000] as $value) {
            $this->assertTrue(Validator::make(['completion' => $value], ['completion' => $field->getRules()])->fails());
        }
        foreach ([10, 50.5, 80] as $value) {
            $this->assertFalse(Validator::make(['completion' => $value], ['completion' => $field->getRules()])->fails());
        }
    }

    public function test_input_enforces_bounds_before_livewire_reads_the_value(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = PercentageField::make('completion')->min(10)->max(80);

        $this->view($field->getViewName(), ['field' => $field])
            ->assertSee('architectNumericBounds')
            ->assertSee('@input.capture="enforce($event.target)"', false)
            ->assertSee('@change.capture="enforce($event.target, true)"', false)
            ->assertSee('min="10"', false)
            ->assertSee('max="80"', false)
            ->assertSee('Maximum value is 80.')
            ->assertSee('role="status"', false);
    }
}
