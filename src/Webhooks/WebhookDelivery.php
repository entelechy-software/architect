<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One webhook to one endpoint, and what became of it.
 *
 * @property int $id
 * @property string $uuid
 * @property string $endpoint_key
 * @property string $endpoint_name
 * @property string $host
 * @property string $event
 * @property array<string, mixed> $payload
 * @property string $status pending | delivered | failed
 * @property int $attempts
 * @property int|null $response_status
 * @property string|null $response_excerpt
 * @property string|null $error
 * @property Carbon|null $last_attempt_at
 * @property Carbon|null $next_retry_at
 * @property Carbon|null $delivered_at
 * @property Carbon $created_at
 */
class WebhookDelivery extends Model
{
    public const PENDING = 'pending';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    protected $table = 'architect_webhook_deliveries';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'last_attempt_at' => 'datetime',
        'next_retry_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function getConnectionName(): ?string
    {
        $connection = config('architect.integrations.connection');

        return is_string($connection) && $connection !== '' ? $connection : null;
    }
}
