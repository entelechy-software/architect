<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues;

/** What a table says about queueing its imports: from how many rows, and where. */
final class TableImportQueue
{
    public function __construct(
        public readonly int $overRows,
        public readonly ?string $connection,
        public readonly ?string $queue,
    ) {}
}
