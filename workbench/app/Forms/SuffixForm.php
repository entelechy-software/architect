<?php

declare(strict_types=1);

namespace Workbench\App\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\CurrencyField;
use Entelechy\Architect\Forms\Fields\DateField;
use Entelechy\Architect\Forms\Fields\IntegerField;
use Entelechy\Architect\Forms\Fields\PercentageField;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;

/** Fields with text after the input, inside its border (suffix()) or after it (append()), next to one without, so their boxes can be compared. */
final class SuffixForm implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('workbench-suffix')->structure([
            TextField::make('subdomain')->label('Subdomain')->suffix('.example.com')->required(),
            IntegerField::make('weight')->label('Weight')->min(0)->suffix('kg'),
            CurrencyField::make('fee')->label('Fee')->currency('GBP')->suffix('per month'),
            SelectField::make('length')->label('Length')->options(['10' => '10', '20' => '20', '50' => '50'])->suffix('cm'),
            DateField::make('due')->label('Due')->hint('The day it is due')->suffix('UTC')->required(),
            IntegerField::make('visits')->label('Visits')->min(0)->append('times a week'),
            IntegerField::make('boxes')->label('Box weight')->min(0)->suffix('kg')->append('per box, at most 25'),
            PercentageField::make('share')->label('Share')->append('of the total'),
            TextField::make('note')->label('Note'),
        ])->fill(['subdomain' => 'acme', 'weight' => 12])
            ->saveUsing(fn (array $data) => null)->build();
    }
}
