<?php

declare(strict_types=1);

namespace Entelechy\Architect\Console\Commands;

use Entelechy\Architect\Mcp\Support\ApiSnapshots;
use Entelechy\Architect\Mcp\Support\ApiUsage;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

final class ArchitectApiUsageCommand extends Command
{
    protected $signature = 'architect:api-usage
        {snapshot : API snapshot JSON path}
        {files* : Explicit PHP files inside the application root}';

    protected $description = 'Report selected literal PHP references to classes in an API snapshot without modifying files.';

    public function handle(ApiSnapshots $snapshots, ApiUsage $usage): int
    {
        try {
            $report = $usage->scan($snapshots->readFile($this->argument('snapshot')), $this->argument('files'), base_path());
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->output->getOutput()->write(json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL, false, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
