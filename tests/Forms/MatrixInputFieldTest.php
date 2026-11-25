<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\MatrixInputField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

class MatrixInputFieldTest extends TestCase
{
    public function test_value_starts_as_an_empty_map_so_nested_row_keys_can_be_set(): void
    {
        $this->assertSame([], MatrixInputField::make('survey')->getDefault());
        $this->assertSame(['Q1' => 'OK'], MatrixInputField::make('survey')->default(['Q1' => 'OK'])->getDefault());
    }

    public function test_each_row_renders_one_radio_per_column_in_a_shared_group(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = MatrixInputField::make('survey')->rows(['Q1', 'Q2'])->columns(['Poor', 'OK', 'Great']);

        $html = (string) $this->view($field->getViewName(), ['field' => $field]);

        $this->assertSame(6, substr_count($html, 'type="radio"'));
        $this->assertSame(3, substr_count($html, 'name="formData.survey.Q1"'));
        $this->assertSame(3, substr_count($html, 'name="formData.survey.Q2"'));
    }
}
