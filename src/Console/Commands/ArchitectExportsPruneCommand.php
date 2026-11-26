<?php

declare(strict_types=1);

namespace Entelechy\Architect\Console\Commands;

use Entelechy\Architect\Queues\Exports\ExportQueue;
use Illuminate\Console\Command;

/** Deletes queued-export files that have passed their expiry. Run daily (Architect schedules it unless switched off). */
final class ArchitectExportsPruneCommand extends Command
{
    protected $signature = 'architect:exports:prune';

    protected $description = 'Delete the files of queued exports that have expired';

    public function handle(ExportQueue $queue): int
    {
        $count = $queue->prune();
        $this->info($count === 1 ? '1 expired export removed.' : "{$count} expired exports removed.");

        return self::SUCCESS;
    }
}
