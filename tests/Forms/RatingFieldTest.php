<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\RatingField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

class RatingFieldTest extends TestCase
{
    public function test_stars_are_labeled_and_the_radiogroup_is_linked_to_the_field_label(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = RatingField::make('score')->label('Rating')->max(5);

        $this->view($field->getViewName(), ['field' => $field])
            ->assertSee('id="field-score-label"', false)
            ->assertSee('id="field-score" class="arch-rating"', false)
            ->assertSee('role="radiogroup" aria-labelledby="field-score-label"', false)
            ->assertSee('aria-label="1 out of 5"', false)
            ->assertSee('aria-label="5 out of 5"', false)
            ->assertSee('wire:model="formData.score"', false);
    }
}
