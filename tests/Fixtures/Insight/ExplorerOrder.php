<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Insight;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ExplorerOrder extends Model
{
    protected $table = 'explorer_orders';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['internal_note'];

    protected $casts = [
        'total' => 'decimal:2',
        'paid' => 'boolean',
        'placed_on' => 'date',
        'shipped_at' => 'datetime',
        'meta' => 'array',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(ExplorerCustomer::class, 'customer_id');
    }

    /** A to-many relation: cannot be shown in a row. */
    public function lines(): HasMany
    {
        return $this->hasMany(ExplorerCustomer::class, 'company_id');
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /** No return type: never called. */
    public function untyped()
    {
        throw new \LogicException('An explorer key must never run this method.');
    }

    protected function headline(): Attribute
    {
        return Attribute::get(fn (): string => strtoupper((string) $this->status).' #'.$this->id);
    }
}
