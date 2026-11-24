<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\CurrencyField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;

class CurrencyBoundsTest extends TestCase
{
    public function test_configured_bounds_are_rendered_and_validated(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = CurrencyField::make('budget')->min(0)->max(250.75);

        $this->view($field->getViewName(), ['field' => $field])
            ->assertSee('architectNumericBounds')
            ->assertSee('@input.capture="enforce($event.target)"', false)
            ->assertSee('@change.capture="enforce($event.target, true)"', false)
            ->assertSee('min="0"', false)
            ->assertSee('max="250.75"', false)
            ->assertSee('step="0.01"', false)
            ->assertSee('Maximum value is 250.75.')
            ->assertSee('role="status"', false);

        foreach ([-0.01, 250.76] as $value) {
            $this->assertTrue(Validator::make(['budget' => $value], ['budget' => $field->getRules()])->fails());
        }
        foreach ([0, 100.25, 250.75] as $value) {
            $this->assertFalse(Validator::make(['budget' => $value], ['budget' => $field->getRules()])->fails());
        }
    }

    public function test_no_bounds_are_added_when_not_configured(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = CurrencyField::make('budget');

        $this->view($field->getViewName(), ['field' => $field])
            ->assertDontSee(' min="', false)
            ->assertDontSee(' max="', false);

        $this->assertFalse(Validator::make(['budget' => 1000000.25], ['budget' => $field->getRules()])->fails());
    }
}
