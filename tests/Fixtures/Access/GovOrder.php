<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Access;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GovOrder extends Model
{
    use SoftDeletes;

    protected $table = 'gov_orders';

    protected $guarded = [];
}
