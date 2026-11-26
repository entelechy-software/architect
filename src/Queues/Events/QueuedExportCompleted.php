<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues\Events;

use Entelechy\Architect\Queues\Exports\QueuedExport;

/** Dispatched when a queued export has completed. */
final class QueuedExportCompleted
{
    public function __construct(public readonly QueuedExport $export) {}
}
