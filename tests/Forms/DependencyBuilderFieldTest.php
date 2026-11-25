<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\DependencyBuilderField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

class DependencyBuilderFieldTest extends TestCase
{
    public function test_value_starts_on_the_first_displayed_field_and_operator(): void
    {
        $default = DependencyBuilderField::make('rule')->availableFields(['status', 'priority'])->getDefault();

        $this->assertSame(['field' => 'status', 'operator' => 'equals', 'value' => null], $default);
        $this->assertSame(['field' => null, 'operator' => 'equals', 'value' => null], DependencyBuilderField::make('rule')->getDefault());
    }

    public function test_a_partial_default_is_merged_over_the_starting_value(): void
    {
        $default = DependencyBuilderField::make('rule')
            ->availableFields(['status', 'priority'])
            ->default(['field' => 'priority', 'value' => 'high'])
            ->getDefault();

        $this->assertSame(['field' => 'priority', 'operator' => 'equals', 'value' => 'high'], $default);
    }

    public function test_each_part_is_labelled_and_bound_inside_one_group(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = DependencyBuilderField::make('rule')->label('Condition')->availableFields(['status']);

        $html = (string) $this->view($field->getViewName(), ['field' => $field]);

        $this->assertSame(1, substr_count($html, 'class="arch-dependency-builder"'));
        foreach (['field', 'operator', 'value'] as $part) {
            $this->assertStringContainsString("wire:model=\"formData.rule.{$part}\"", $html);
            $this->assertStringContainsString('for="field-rule-'.$part.'"', $html);
            $this->assertStringContainsString('id="field-rule-'.$part.'"', $html);
        }
        $this->assertStringContainsString('role="group" aria-label="Condition"', $html);
    }
}
