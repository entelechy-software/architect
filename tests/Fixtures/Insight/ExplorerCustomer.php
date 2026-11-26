<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Insight;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExplorerCustomer extends Model
{
    protected $table = 'explorer_customers';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['api_token'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(ExplorerCompany::class, 'company_id');
    }
}
