<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\RecurrenceBuilderField;
use Entelechy\Architect\Tests\TestCase;

class RecurrenceBuilderFieldTest extends TestCase
{
    public function test_value_starts_on_the_displayed_frequency(): void
    {
        $this->assertSame(
            ['freq' => 'daily', 'interval' => null, 'until' => null],
            RecurrenceBuilderField::make('schedule')->getDefault(),
        );
        $this->assertSame(
            ['freq' => 'monthly', 'interval' => 2, 'until' => null],
            RecurrenceBuilderField::make('schedule')->frequencies(['monthly', 'weekly'])->default(['interval' => 2])->getDefault(),
        );
        $this->assertSame('weekly', RecurrenceBuilderField::make('schedule')->default(['freq' => 'weekly'])->getDefault()['freq']);
    }
}
