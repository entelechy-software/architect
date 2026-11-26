<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues;

/** What a table says about queueing its bulk actions: from how many records, which actions, where. */
final class TableBulkQueue
{
    /** @param  list<string>|null  $only  the bulk action keys to queue (null: all of them, except export, which has its own queue) */
    public function __construct(
        public readonly int $overRecords,
        public readonly ?array $only,
        public readonly ?string $connection,
        public readonly ?string $queue,
        public readonly int $chunk,
    ) {}

    public function covers(string $key, int $records): bool
    {
        return $records > $this->overRecords
            && $key !== 'export'
            && ($this->only === null || in_array($key, $this->only, true));
    }
}
