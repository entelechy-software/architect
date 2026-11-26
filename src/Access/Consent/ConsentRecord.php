<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Consent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One time a subject agreed to a version of a consent policy. Rows are never rewritten except to stamp `withdrawn_at`,
 * so the table is the history.
 *
 * @property int $id
 * @property string $subject_type
 * @property string $subject_id
 * @property string $policy
 * @property string $version
 * @property Carbon $granted_at
 * @property Carbon|null $withdrawn_at
 * @property string|null $source
 * @property string|null $recorded_by
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $note
 */
class ConsentRecord extends Model
{
    protected $table = 'architect_consents';

    protected $guarded = [];

    protected $casts = [
        'granted_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    public function getConnectionName(): ?string
    {
        $connection = config('architect.governance.connection');

        return is_string($connection) && $connection !== '' ? $connection : null;
    }
}
