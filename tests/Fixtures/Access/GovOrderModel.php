<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Access;

use Entelechy\Architect\Table\AbstractEloquentDataModel;

final class GovOrderModel extends AbstractEloquentDataModel
{
    public function modelClass(): string
    {
        return GovOrder::class;
    }
}
