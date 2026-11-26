<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Insight;

use Illuminate\Database\Eloquent\Model;

class ExplorerCompany extends Model
{
    protected $table = 'explorer_companies';

    public $timestamps = false;

    protected $guarded = [];
}
