<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Console;

use Entelechy\Architect\Mcp\Support\ApiMigrationReview;
use Entelechy\Architect\Mcp\Support\ApiSnapshots;
use Entelechy\Architect\Mcp\Support\ApiUsage;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Artisan;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

final class ArchitectApiUsageTest extends TestCase
{
    public function test_reports_only_resolved_literal_references_without_executing_source(): void
    {
        $root = dirname(__DIR__, 2);
        $path = 'tests/Fixtures/usage/host.php';
        $snapshot = (new ApiSnapshots)->readFile(__DIR__.'/../Fixtures/api-snapshots/after.json');
        $report = (new ApiUsage)->scan($snapshot, [$path], $root);

        self::assertSame('fixture-2', $report['snapshot']['package_version']);
        self::assertSame([['path' => $path, 'sha256' => hash_file('sha256', $root.'/'.$path)]], $report['files']);
        self::assertSame(
            ['static_call', 'static_call', 'static_call', 'static_call', 'construction', 'class_reference', 'static_call', 'static_call', 'static_call', 'static_call', 'static_call', 'static_call'],
            array_column($report['references'], 'kind'),
        );
        self::assertSame(
            ['legacy', 'toggle', 'notInSnapshot', 'someMethod', null, null, 'added', 'toggle', 'toggle', 'legacy', 'toggle', 'toggle'],
            array_map(static fn (array $reference): ?string => $reference['method'] ?? null, $report['references']),
        );
        self::assertSame('deprecated', $report['references'][0]['snapshot_status']);
        self::assertSame('recorded', $report['references'][1]['snapshot_status']);
        self::assertSame('not_recorded', $report['references'][2]['snapshot_status']);
        self::assertSame('class_unavailable', $report['references'][3]['snapshot_status']);
        self::assertFalse($report['references'][3]['class_available']);
        self::assertTrue($report['references'][4]['class_available']);
        self::assertFalse($report['references'][6]['snapshot_static']);
        self::assertSame(10, $report['references'][0]['line']);
        self::assertStringContainsString('Instance calls', $report['scope']);
    }

    public function test_cli_returns_json_and_rejects_duplicate_outside_and_blade_paths(): void
    {
        $root = dirname(__DIR__, 2);
        $app = $this->app ?? throw new LogicException('Laravel application is not initialized.');
        $previous = $app->basePath();
        $app->setBasePath($root);
        $snapshot = __DIR__.'/../Fixtures/api-snapshots/after.json';
        $path = 'tests/Fixtures/usage/host.php';
        try {
            self::assertSame(0, Artisan::call('architect:api-usage', ['snapshot' => $snapshot, 'files' => [$path]]));
            self::assertCount(12, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['references']);
            $buffer = new BufferedOutput;
            $style = new class(new ArrayInput([]), $buffer) extends OutputStyle
            {
                /** @param string|iterable<string> $messages */
                public function write(string|iterable $messages, bool $newline = false, int $options = 0): void
                {
                    parent::write('corrupted', $newline, $options);
                }
            };
            self::assertSame(0, Artisan::call('architect:api-usage', ['snapshot' => $snapshot, 'files' => [$path]], $style));
            self::assertCount(12, json_decode($buffer->fetch(), true, flags: JSON_THROW_ON_ERROR)['references']);
            self::assertSame(1, Artisan::call('architect:api-usage', ['snapshot' => $snapshot, 'files' => [$path, $path]]));
            self::assertStringContainsString('more than once', Artisan::output());
            self::assertSame(1, Artisan::call('architect:api-usage', ['snapshot' => $snapshot, 'files' => ['/etc/passwd']]));
            self::assertStringContainsString('inside the application root', Artisan::output());
            self::assertSame(1, Artisan::call('architect:api-usage', ['snapshot' => $snapshot, 'files' => ['resources/views/examples/single-choice.blade.php']]));
            self::assertStringContainsString('non-Blade PHP', Artisan::output());
        } finally {
            $app->setBasePath($previous);
        }
    }

    public function test_migration_report_correlates_selected_references_without_rewriting_source(): void
    {
        $root = dirname(__DIR__, 2);
        $path = 'tests/Fixtures/usage/host.php';
        $beforePath = __DIR__.'/../Fixtures/api-snapshots/before.json';
        $afterPath = __DIR__.'/../Fixtures/api-snapshots/after.json';
        $beforeHash = hash_file('sha256', $beforePath);
        $afterHash = hash_file('sha256', $afterPath);
        $sourceHash = hash_file('sha256', $root.'/'.$path);
        $snapshots = new ApiSnapshots;
        $report = (new ApiMigrationReview)->review(
            $snapshots->readFile($beforePath),
            $snapshots->readFile($afterPath),
            [$path],
            $root,
        );
        $deprecation = array_values(array_filter($report['reviews'], static fn (array $review): bool => $review['method'] === 'legacy' && $review['change'] === 'deprecation_added'))[0];
        self::assertTrue($deprecation['selected_references_found']);
        self::assertSame(['static_call', 'static_call'], array_column($deprecation['selected_references'], 'kind'));
        self::assertContains(10, array_column($deprecation['selected_references'], 'line'));
        self::assertStringContainsString('not proof of no usage', $report['scope']);
        self::assertSame($sourceHash, $report['files'][0]['sha256']);
        self::assertSame($beforeHash, hash_file('sha256', $beforePath));
        self::assertSame($afterHash, hash_file('sha256', $afterPath));
        self::assertSame($sourceHash, hash_file('sha256', $root.'/'.$path));

        $app = $this->app ?? throw new LogicException('Laravel application is not initialized.');
        $previous = $app->basePath();
        $app->setBasePath($root);
        try {
            self::assertSame(0, Artisan::call('architect:api-migration', [
                'before' => $beforePath,
                'after' => $afterPath,
                'files' => [$path],
            ]));
            $cliReport = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($report, $cliReport);
            self::assertSame(1, Artisan::call('architect:api-migration', [
                'before' => $beforePath,
                'after' => $afterPath,
                'files' => ['/etc/passwd'],
            ]));
            self::assertStringContainsString('inside the application root', Artisan::output());
        } finally {
            $app->setBasePath($previous);
        }
    }

    public function test_malformed_and_oversized_sources_fail_explicitly(): void
    {
        $root = sys_get_temp_dir().'/architect-usage-'.bin2hex(random_bytes(8));
        mkdir($root);
        $path = $root.'/example.php';
        $link = $root.'/linked.php';
        $snapshot = (new ApiSnapshots)->readFile(__DIR__.'/../Fixtures/api-snapshots/after.json');
        try {
            file_put_contents($path, '<?php function (SENSITIVE_TOKEN');
            try {
                (new ApiUsage)->scan($snapshot, ['example.php'], $root);
                self::fail('Malformed PHP must fail.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('Cannot parse PHP', $exception->getMessage());
                self::assertStringNotContainsString('SENSITIVE_TOKEN', $exception->getMessage());
            }
            file_put_contents($path, str_repeat('x', 1_048_577));
            try {
                (new ApiUsage)->scan($snapshot, ['example.php'], $root);
                self::fail('Oversized PHP must fail.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('exceeds 1 MiB', $exception->getMessage());
            }
            symlink(__FILE__, $link);
            try {
                (new ApiUsage)->scan($snapshot, ['linked.php'], $root);
                self::fail('A symlink outside the application must fail.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('inside the application root', $exception->getMessage());
            }
        } finally {
            unlink($path);
            if (is_link($link)) {
                unlink($link);
            }
            rmdir($root);
        }
    }
}
