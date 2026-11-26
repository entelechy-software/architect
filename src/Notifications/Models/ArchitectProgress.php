<?php

declare(strict_types=1);

namespace Entelechy\Architect\Notifications\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * The live state of one long-running job for one recipient (see Architect::progress()).
 *
 * Table: architect_progress. Old rows are removed by `php artisan model:prune`.
 *
 * @property int $id
 * @property int $recipient_id
 * @property string $key
 * @property string|null $label
 * @property string $status
 * @property int $current
 * @property int|null $total
 * @property string|null $message
 * @property string|null $action_url
 * @property string|null $action_label
 * @property Carbon|null $finished_at
 * @property Carbon|null $dismissed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ArchitectProgress extends Model
{
    use MassPrunable;

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    /** @var string */
    protected $table = 'architect_progress';

    /** @var list<string> */
    protected $fillable = [
        'recipient_id', 'key', 'label', 'status', 'current', 'total', 'message',
        'action_url', 'action_label', 'finished_at', 'dismissed_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'current' => 'integer',
        'total' => 'integer',
        'finished_at' => 'datetime',
        'dismissed_at' => 'datetime',
    ];

    public function getConnectionName(): string
    {
        return config('architect.notifications.connection', config('database.default', 'mysql'));
    }

    public function isRunning(): bool
    {
        return $this->status === self::RUNNING;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::COMPLETED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::FAILED;
    }

    /** Running, but not updated for `architect.progress.stale_after_minutes`: the job most likely died. */
    public function isStale(): bool
    {
        return $this->isRunning()
            && $this->updated_at->lt(now()->subMinutes((int) config('architect.progress.stale_after_minutes', 10)));
    }

    /** Whole percent done (0–100), or null while the total is unknown. */
    public function percent(): ?int
    {
        if ($this->total === null) {
            return null;
        }

        if ($this->total <= 0) {
            return $this->isCompleted() ? 100 : 0;
        }

        return (int) max(0, min(100, floor($this->current / $this->total * 100)));
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForRecipient(Builder $query, int|string $recipientId): Builder
    {
        return $query->where('recipient_id', $recipientId);
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('updated_at', '<', now()->subHours((int) config('architect.progress.retention_hours', 24)));
    }
}
