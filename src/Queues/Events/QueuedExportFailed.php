<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues\Events;

use Entelechy\Architect\Queues\Exports\QueuedExport;

/** Dispatched when a queued export has failed. */
final class QueuedExportFailed
{
    public function __construct(public readonly QueuedExport $export) {}
}
