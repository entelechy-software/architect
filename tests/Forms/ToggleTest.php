<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\Toggle;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

class ToggleTest extends TestCase
{
    public function test_label_precedes_and_is_associated_with_the_switch(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = Toggle::make('is_active')->label('Active')->hint('Enable this account.');

        $html = (string) $this->view($field->getViewName(), ['field' => $field])
            ->assertSee('for="field-is_active"', false)
            ->assertSee('id="field-is_active"', false)
            ->assertSee('role="switch"', false)
            ->assertSee(':aria-checked="on ? \'true\' : \'false\'"', false)
            ->assertSee('@click="on = !on"', false)
            ->assertSee('Enable this account.');

        $this->assertSame(1, substr_count($html, 'class="arch-field__label"'));
        $this->assertLessThan(strpos($html, 'class="arch-toggle"'), strpos($html, 'class="arch-field__label"'));
    }

    public function test_state_labels_are_safely_encoded_and_errors_use_the_shared_wrapper(): void
    {
        $this->withViewErrors(['formData.is_active' => 'Invalid active state.']);
        $field = Toggle::make('is_active')->onLabel("It's active")->offLabel('Not "active"');

        $this->view($field->getViewName(), ['field' => $field])
            ->assertSee('\u0027', false)
            ->assertSee('\u0022', false)
            ->assertSee('data-invalid="true"', false)
            ->assertSee('Invalid active state.');
    }
}
