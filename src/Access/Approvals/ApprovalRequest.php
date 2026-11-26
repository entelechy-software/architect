<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Approvals;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A change held for approval: what was asked, by whom, and how it was decided.
 *
 * @property int $id
 * @property string $definition_class
 * @property string $action create | update | delete | archive | restore
 * @property int|null $record_id
 * @property string|null $record_label
 * @property string|null $record_version
 * @property array<string, mixed>|null $payload
 * @property array<string, mixed>|null $original
 * @property string|null $reason
 * @property string $status pending | approved | rejected | cancelled
 * @property string $requested_by
 * @property string|null $requested_by_label
 * @property string|null $decided_by
 * @property string|null $decided_by_label
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property Carbon $created_at
 */
class ApprovalRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected $table = 'architect_approvals';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'original' => 'array',
        'decided_at' => 'datetime',
    ];

    public function getConnectionName(): ?string
    {
        $connection = config('architect.governance.connection');

        return is_string($connection) && $connection !== '' ? $connection : null;
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }
}
