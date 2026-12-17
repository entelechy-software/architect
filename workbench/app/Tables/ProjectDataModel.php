<?php

declare(strict_types=1);

namespace Workbench\App\Tables;

use Entelechy\Architect\Table\AbstractEloquentDataModel;
use Workbench\App\Models\Project;

final class ProjectDataModel extends AbstractEloquentDataModel
{
    public function modelClass(): string
    {
        return Project::class;
    }
}
