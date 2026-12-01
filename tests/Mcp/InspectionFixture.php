<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Mcp;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\TextField;

final class InspectionFixture implements ProvidesFormDefinition
{
    public static int $calls = 0;

    public static function definition(): ArchitectFormDefinition
    {
        self::$calls++;

        return Architect::form('fixture-key')
            ->field(TextField::make('display_name')->label('Display name'))
            ->onSavedDispatch('fixture-saved', ['token' => 'sensitive-fixture-value'])
            ->build();
    }
}
