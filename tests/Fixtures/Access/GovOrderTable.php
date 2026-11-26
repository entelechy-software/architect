<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Access;

use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\TableBuilder;

/** A table that offers every action, for governance and approval tests. */
class GovOrderTable implements ProvidesTableDefinition
{
    public static function builder(): TableBuilder
    {
        return TableBuilder::make()
            ->title('Orders')
            ->model(GovOrderModel::class)
            ->permissions(read: 'orders.read', create: 'orders.create', modify: 'orders.modify', remove: 'orders.remove')
            ->column(Column::make('name')->label('Name')->type('text')->rules('required|string|max:50')->searchable())
            ->column(Column::make('amount')->label('Amount')->type('number')->rules('required|integer'))
            ->formMode(create: 'slide-over', modify: 'slide-over')
            ->archivable(allowDelete: true)
            ->deletable()
            ->bulkActions(delete: true, archive: true, restore: true)
            ->exportable(['csv'])
            ->paginate(10);
    }

    public static function definition(): ArchitectTableDefinition
    {
        return static::builder()->build();
    }
}
