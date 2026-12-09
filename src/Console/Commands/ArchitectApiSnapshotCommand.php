<?php

declare(strict_types=1);

namespace Entelechy\Architect\Console\Commands;

use Entelechy\Architect\Mcp\Support\ApiSnapshots;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

final class ArchitectApiSnapshotCommand extends Command
{
    protected $signature = 'architect:api-snapshot
        {--class=* : Fully qualified Architect class to capture; repeat for each class}
        {--schema=2 : Snapshot schema version, 1, 2 or 3}';

    protected $description = 'Emit a read-only API method inventory for selected package classes as JSON.';

    public function handle(ApiSnapshots $snapshots): int
    {
        $schema = $this->option('schema');
        if (! in_array($schema, ['1', '2', '3'], true)) {
            $this->error('API snapshot schema must be 1, 2 or 3.');

            return self::INVALID;
        }
        try {
            $snapshot = $snapshots->capture($this->option('class'), (int) $schema);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->output->getOutput()->write(json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL, false, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
