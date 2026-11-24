<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\IntegerField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;

class IntegerBoundsTest extends TestCase
{
    public function test_bounds_are_rendered_and_server_validation_remains_enforced(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = IntegerField::make('quantity')->min(0)->max(100);

        $this->view($field->getViewName(), ['field' => $field])
            ->assertSee('architectNumericBounds')
            ->assertSee('@input.capture="enforce($event.target)"', false)
            ->assertSee('@change.capture="enforce($event.target, true)"', false)
            ->assertSee('min="0"', false)
            ->assertSee('max="100"', false)
            ->assertSee('Maximum value is 100.')
            ->assertSee('role="status"', false);

        foreach ([-1, 101, 1.5] as $value) {
            $this->assertTrue(Validator::make(['quantity' => $value], ['quantity' => $field->getRules()])->fails());
        }
        foreach ([0, 50, 100] as $value) {
            $this->assertFalse(Validator::make(['quantity' => $value], ['quantity' => $field->getRules()])->fails());
        }
    }

    public function test_unconfigured_bounds_are_not_added(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = IntegerField::make('quantity');

        $this->view($field->getViewName(), ['field' => $field])
            ->assertDontSee(' min="', false)
            ->assertDontSee(' max="', false);
    }
}
