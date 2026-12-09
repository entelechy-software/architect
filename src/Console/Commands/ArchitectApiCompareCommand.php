<?php

declare(strict_types=1);

namespace Entelechy\Architect\Console\Commands;

use Entelechy\Architect\Mcp\Support\ApiSnapshots;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

final class ArchitectApiCompareCommand extends Command
{
    protected $signature = 'architect:api-compare {before : Baseline JSON snapshot path} {after : Current JSON snapshot path}';

    protected $description = 'Compare selected package API method inventories without modifying files.';

    public function handle(ApiSnapshots $snapshots): int
    {
        try {
            $report = $snapshots->compare(
                $snapshots->readFile($this->argument('before')),
                $snapshots->readFile($this->argument('after')),
            );
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->output->getOutput()->write(json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL, false, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
