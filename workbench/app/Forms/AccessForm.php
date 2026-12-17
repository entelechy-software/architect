<?php

declare(strict_types=1);

namespace Workbench\App\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\DualListboxField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;

/** Grants a person permissions with a dual list box. */
final class AccessForm implements ProvidesFormDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('workbench-access')->structure([
            TextField::make('person')->label('Person')->required(),
            DualListboxField::make('permissions')->label('Permissions')
                ->availableLabel('Available')
                ->selectedLabel('Granted')
                ->options([
                    'projects.read' => 'Read projects',
                    'projects.create' => 'Create projects',
                    'projects.modify' => 'Edit projects',
                    'projects.remove' => 'Remove projects',
                    'reports.export' => 'Export reports',
                ]),
        ])->fill(['person' => 'Ada Lovelace', 'permissions' => ['projects.read']])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })->build();
    }
}
