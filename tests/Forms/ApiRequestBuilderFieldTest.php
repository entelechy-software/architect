<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\ApiRequestBuilderField;
use Entelechy\Architect\Tests\TestCase;

class ApiRequestBuilderFieldTest extends TestCase
{
    public function test_value_starts_on_the_displayed_method(): void
    {
        $this->assertSame(
            ['method' => 'GET', 'url' => null, 'body' => null],
            ApiRequestBuilderField::make('request')->getDefault(),
        );
        $this->assertSame(
            ['method' => 'POST', 'url' => 'https://example.test', 'body' => null],
            ApiRequestBuilderField::make('request')->methods(['PUT'])->default(['method' => 'POST', 'url' => 'https://example.test'])->getDefault(),
        );
    }
}
