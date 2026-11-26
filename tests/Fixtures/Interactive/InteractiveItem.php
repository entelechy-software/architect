<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Interactive;

use Illuminate\Database\Eloquent\Model;

/** A row that can play a category (parent_id), a deal (stage) or a list entry (sort_order) in the interactive tests. */
class InteractiveItem extends Model
{
    protected $table = 'interactive_items';

    protected $guarded = [];
}
