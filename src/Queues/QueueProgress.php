<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues;

use Closure;
use Entelechy\Architect\Architect;
use Entelechy\Architect\Notifications\ProgressBuilder;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Tells the person who started queued work how it is going, in the app (a progress notification).
 *
 * A convenience: it needs a numeric user id and the progress table, and the work is not undone, or stopped, by either being
 * missing.
 */
final class QueueProgress
{
    /** @param  Closure(ProgressBuilder): ProgressBuilder  $configure */
    public static function report(string $key, ?Authenticatable $user, Closure $configure): void
    {
        $id = $user?->getAuthIdentifier();

        if (! is_numeric($id)) {
            return;
        }

        try {
            $configure(Architect::progress($key)->for((int) $id))->send();
        } catch (\Throwable $e) {
            logger()->warning('Progress for queued work could not be reported: '.$e->getMessage());
        }
    }
}
