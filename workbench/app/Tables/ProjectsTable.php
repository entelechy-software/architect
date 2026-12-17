<?php

declare(strict_types=1);

namespace Workbench\App\Tables;

use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\TableBuilder;
use Workbench\App\Models\Owner;

/**
 * Projects with a modal create form and inline editing: the name and budget refer to each other, so clicking either
 * opens the whole row; the status stands alone, so clicking it edits just that cell. "Active" is a toggle switch.
 */
class ProjectsTable implements ProvidesTableDefinition
{
    public static function builder(): TableBuilder
    {
        return TableBuilder::make()
            ->title('Projects')
            ->model(ProjectDataModel::class)
            ->permissions(read: 'projects.read', create: 'projects.create', modify: 'projects.modify', remove: 'projects.remove')
            ->column(Column::make('name')->label('Name')->type('text')->rules('required|string|max:80|required_with:budget')->searchable()->sortable())
            ->column(Column::make('budget')->label('Budget')->type('number')->rules('required|integer|min:0|required_with:name')->sortable())
            ->column(Column::make('status')->label('Status')->type('select')->options([
                'planned' => 'Planned',
                'active' => 'In progress',
                'done' => 'Done',
            ])->rules('required|in:planned,active,done')->badge())
            ->column(Column::make('owner_id')->label('Owner')->type('lookup')->rules('nullable|exists:'.Owner::class.',id'))
            ->column(Column::make('active')->label('Active')->type('checkbox')->toggleable())
            ->formMode(create: 'modal', modify: 'inline')
            ->exportable(['csv'])
            ->paginate(10);
    }

    public static function definition(): ArchitectTableDefinition
    {
        return static::builder()->build();
    }
}
