<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues\Exports;

/** What a table says about queueing its exports: from how many rows, where, and who is told. */
final class TableExportQueue
{
    /**
     * @param  list<string>  $notify  Laravel notification channels to tell the person when the file is ready ('mail'); empty tells them in the app only
     */
    public function __construct(
        public readonly int $overRows,
        public readonly ?string $connection,
        public readonly ?string $queue,
        public readonly array $notify,
    ) {}
}
