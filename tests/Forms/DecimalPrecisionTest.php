<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\DecimalField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;

class DecimalPrecisionTest extends TestCase
{
    public function test_configured_precision_is_enforced_server_side(): void
    {
        foreach ([0, 2, 3] as $places) {
            $field = DecimalField::make('weight')->decimals($places);
            $valid = $places === 0 ? '12' : '12.'.str_repeat('3', $places);
            $invalid = '12.'.str_repeat('3', $places + 1);
            $this->assertFalse(Validator::make(['weight' => $valid], ['weight' => $field->getRules()])->fails());
            $this->assertFalse(Validator::make(['weight' => '12'], ['weight' => $field->getRules()])->fails());
            $this->assertTrue(Validator::make(['weight' => $invalid], ['weight' => $field->getRules()])->fails());
        }
    }

    public function test_precision_is_wired_before_livewire_updates(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = DecimalField::make('weight')->decimals(3);

        $this->view($field->getViewName(), ['field' => $field])
            ->assertSee('decimals: 3', false)
            ->assertSee('step="0.001"', false)
            ->assertSee('@input.capture="enforce($event.target)"', false)
            ->assertSee('Use at most 3 decimal places.')
            ->assertSee('role="status"', false);
    }
}
