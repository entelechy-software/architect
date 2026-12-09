<?php

declare(strict_types=1);

namespace Entelechy\Architect\Console\Commands;

use Entelechy\Architect\Mcp\Support\ApiMigrationReview;
use Entelechy\Architect\Mcp\Support\ApiSnapshots;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

final class ArchitectApiMigrationCommand extends Command
{
    protected $signature = 'architect:api-migration
        {before : Baseline API snapshot JSON path}
        {after : Current API snapshot JSON path}
        {files* : Explicit PHP files inside the application root}';

    protected $description = 'Correlate API changes with selected local PHP references without modifying application files.';

    public function handle(ApiSnapshots $snapshots, ApiMigrationReview $migration): int
    {
        try {
            $report = $migration->review(
                $snapshots->readFile($this->argument('before')),
                $snapshots->readFile($this->argument('after')),
                $this->selectedFiles($this->argument('files')),
                base_path(),
            );
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->output->getOutput()->write(json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL, false, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function selectedFiles(mixed $files): array
    {
        if (! is_array($files) || ! array_is_list($files)) {
            throw new InvalidArgumentException('Select one or more PHP files.');
        }
        $selected = [];
        foreach ($files as $file) {
            if (! is_string($file)) {
                throw new InvalidArgumentException('Each selected file path must be a string.');
            }
            $selected[] = $file;
        }

        return $selected;
    }
}
