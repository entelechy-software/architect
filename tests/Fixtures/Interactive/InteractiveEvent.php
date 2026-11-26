<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Interactive;

use Illuminate\Database\Eloquent\Model;

/** An appointment-like record for the calendar tests. */
class InteractiveEvent extends Model
{
    protected $table = 'interactive_events';

    protected $guarded = [];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'day' => 'date',
        'all_day' => 'boolean',
    ];
}
