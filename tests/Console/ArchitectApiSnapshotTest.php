<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Console;

use Entelechy\Architect\Mcp\ArchitectServer;
use Entelechy\Architect\Mcp\Support\ApiSnapshots;
use Entelechy\Architect\Mcp\Tools\ArchitectApiCompareTool;
use Entelechy\Architect\Mcp\Tools\ArchitectApiSnapshotTool;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use InvalidArgumentException;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Mcp\Server\Transport\StdioTransport;

final class ArchitectApiSnapshotTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), McpServiceProvider::class];
    }

    public function test_capture_and_protocol_expose_real_methods_without_executing_them(): void
    {
        $missing = 'Entelechy\\Architect\\MissingExample';
        self::assertSame(0, Artisan::call('architect:api-snapshot', ['--class' => [$missing, TableBuilder::class]]));
        $snapshot = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(2, $snapshot['schema_version']);
        self::assertSame([$missing, TableBuilder::class], array_column($snapshot['classes'], 'class'));
        self::assertFalse($snapshot['classes'][0]['available']);
        self::assertTrue($snapshot['classes'][1]['available']);
        self::assertContains('column', array_column($snapshot['classes'][1]['methods'], 'name'));
        $methods = array_column($snapshot['classes'][1]['methods'], null, 'name');
        self::assertTrue($methods['requiresDeletionReason']['deprecated']);
        self::assertTrue($methods['make']['static']);
        self::assertFalse($methods['column']['static']);
        self::assertSame(TableBuilder::class, $methods['column']['signature']['declared_in']);
        self::assertSame('Entelechy\\Architect\\Table\\Column', $methods['column']['signature']['parameters'][0]['type']);
        self::assertFalse($methods['column']['signature']['parameters'][0]['has_default']);
        self::assertSame((string) (new \ReflectionMethod(TableBuilder::class, 'column'))->getReturnType(), $methods['column']['signature']['return_type']);
        self::assertSame($snapshot, (new ApiSnapshots)->fromJson(json_encode($snapshot, JSON_THROW_ON_ERROR)));
        self::assertSame([], (new ApiSnapshots)->compare($snapshot, $snapshot)['changes']);
        self::assertCount(1, (new ApiSnapshots)->compare($snapshot, $snapshot)['unavailable_classes']);

        ArchitectServer::tool(ArchitectApiSnapshotTool::class, ['classes' => [TableBuilder::class]])
            ->assertOk()->assertSee(['column', 'package_version']);
        ArchitectServer::tool(ArchitectApiSnapshotTool::class, ['classes' => ['DateTime']])->assertHasErrors();
        self::assertSame(1, Artisan::call('architect:api-snapshot', ['--class' => [TableBuilder::class, TableBuilder::class]]));
        self::assertSame(1, Artisan::call('architect:api-snapshot', ['--class' => ['DateTime']]));
        self::assertSame(1, Artisan::call('architect:api-snapshot'));
        self::assertSame(2, Artisan::call('architect:api-snapshot', ['--class' => [TableBuilder::class], '--schema' => '3']));

        self::assertSame(0, Artisan::call('architect:api-snapshot', ['--class' => [TableBuilder::class], '--schema' => '1']));
        $legacy = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $legacy['schema_version']);
        self::assertArrayNotHasKey('signature', $legacy['classes'][0]['methods'][0]);
        ArchitectServer::tool(ArchitectApiSnapshotTool::class, ['classes' => [TableBuilder::class], 'schema_version' => 1])
            ->assertOk()->assertDontSee('returns_reference');
    }

    public function test_compare_reports_focused_changes_and_unavailable_classes_without_writing(): void
    {
        $before = __DIR__.'/../Fixtures/api-snapshots/before.json';
        $after = __DIR__.'/../Fixtures/api-snapshots/after.json';
        $beforeHash = hash_file('sha256', $before);
        $afterHash = hash_file('sha256', $after);
        self::assertSame(0, Artisan::call('architect:api-compare', ['before' => $before, 'after' => $after]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('fixture-1', $report['before']['package_version']);
        self::assertSame('fixture-2', $report['after']['package_version']);
        self::assertSame(['method_added', 'deprecation_added', 'method_removed', 'deprecation_removed', 'static_changed'], array_column($report['changes'], 'change'));
        self::assertFalse($report['changes'][4]['before']);
        self::assertTrue($report['changes'][4]['after']);
        self::assertCount(2, $report['unavailable_classes']);
        self::assertFalse($report['unavailable_classes'][1]['before']);
        self::assertTrue($report['unavailable_classes'][1]['after']);
        self::assertStringContainsString('signatures, constructors', $report['notice']);
        self::assertSame($beforeHash, hash_file('sha256', $before));
        self::assertSame($afterHash, hash_file('sha256', $after));

        ArchitectServer::tool(ArchitectApiCompareTool::class, [
            'before_json' => file_get_contents($before),
            'after_json' => file_get_contents($after),
        ])->assertOk()->assertSee(['method_removed', 'deprecation_added', 'unavailable_classes']);
        ArchitectServer::tool(ArchitectApiCompareTool::class, ['before_json' => '{}', 'after_json' => '{}'])->assertHasErrors();
    }

    public function test_malformed_snapshots_and_mismatched_scopes_fail(): void
    {
        $snapshots = new ApiSnapshots;
        $baseline = $snapshots->readFile(__DIR__.'/../Fixtures/api-snapshots/before.json');
        $other = $baseline;
        array_pop($other['classes']);
        try {
            $snapshots->compare($baseline, $other);
            self::fail('Mismatched snapshot scopes must fail.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('same selected class', $exception->getMessage());
        }

        $bad = $baseline;
        $bad['classes'][0]['methods'][] = $bad['classes'][0]['methods'][0];
        $unsupported = $baseline;
        $unsupported['schema_version'] = 3;
        $invalidMethod = $baseline;
        $invalidMethod['classes'][0]['methods'][0]['static'] = 'false';
        foreach (['{', json_encode($bad, JSON_THROW_ON_ERROR), json_encode($unsupported, JSON_THROW_ON_ERROR), json_encode($invalidMethod, JSON_THROW_ON_ERROR), str_repeat('x', 4_194_305)] as $json) {
            try {
                $snapshots->fromJson($json);
                self::fail('Malformed snapshots must fail.');
            } catch (InvalidArgumentException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }

        }
        self::assertSame(1, Artisan::call('architect:api-compare', ['before' => '/missing-snapshot', 'after' => '/missing-snapshot']));
        self::assertStringContainsString('Cannot read', Artisan::output());
    }

    public function test_version_two_compares_signatures_and_rejects_mixed_schemas(): void
    {
        $snapshots = new ApiSnapshots;
        $beforePath = __DIR__.'/../Fixtures/api-snapshots/signature-before.json';
        $afterPath = __DIR__.'/../Fixtures/api-snapshots/signature-after.json';
        $before = $snapshots->readFile($beforePath);
        $after = $snapshots->readFile($afterPath);
        $report = $snapshots->compare($before, $after);
        self::assertSame(['signature_changed'], array_column($report['changes'], 'change'));
        self::assertSame('string', $report['changes'][0]['before']['parameters'][0]['type']);
        self::assertSame('int|string', $report['changes'][0]['after']['parameters'][0]['type']);
        self::assertStringContainsString('not default values', $report['notice']);
        self::assertSame(0, Artisan::call('architect:api-compare', ['before' => $beforePath, 'after' => $afterPath]));
        self::assertStringContainsString('signature_changed', Artisan::output());
        $mutations = [
            static function (&$signature): void {
                $signature['declared_in'] = 'Entelechy\\Architect\\Fixtures\\ParentBuilder';
            },
            static function (&$signature): void {
                $signature['parameters'][0]['name'] = 'title';
            },
            static function (&$signature): void {
                $signature['parameters'][0]['by_reference'] = true;
            },
            static function (&$signature): void {
                $signature['parameters'][1]['variadic'] = true;
            },
            static function (&$signature): void {
                $signature['parameters'][1]['optional'] = false;
            },
            static function (&$signature): void {
                $signature['parameters'][1]['has_default'] = false;
            },
            static function (&$signature): void {
                $signature['parameters'] = array_reverse($signature['parameters']);
            },
            static function (&$signature): void {
                $signature['return_type'] = null;
            },
            static function (&$signature): void {
                $signature['returns_reference'] = true;
            },
        ];
        foreach ($mutations as $mutate) {
            $modified = $before;
            $mutate($modified['classes'][0]['methods'][0]['signature']);
            $validated = $snapshots->fromJson(json_encode($modified, JSON_THROW_ON_ERROR));
            self::assertSame(['signature_changed'], array_column($snapshots->compare($before, $validated)['changes'], 'change'));
        }
        ArchitectServer::tool(ArchitectApiCompareTool::class, [
            'before_json' => file_get_contents($beforePath),
            'after_json' => file_get_contents($afterPath),
        ])->assertOk()->assertSee('signature_changed');

        $legacyPath = __DIR__.'/../Fixtures/api-snapshots/before.json';
        self::assertSame(1, Artisan::call('architect:api-compare', ['before' => $legacyPath, 'after' => $afterPath]));
        self::assertStringContainsString('same schema', Artisan::output());

        $invalid = $before;
        unset($invalid['classes'][0]['methods'][0]['signature']['parameters'][0]['by_reference']);
        try {
            $snapshots->fromJson(json_encode($invalid, JSON_THROW_ON_ERROR));
            self::fail('Incomplete signatures must fail validation.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('signature parameter', $exception->getMessage());
        }
    }

    public function test_signature_inspection_does_not_evaluate_object_defaults(): void
    {
        SnapshotDefaultFixture::$constructed = 0;
        $signature = (new \ReflectionMethod(ApiSnapshots::class, 'signature'))
            ->invoke(new ApiSnapshots, new \ReflectionMethod(SnapshotDefaultFixture::class, 'example'));
        self::assertTrue($signature['parameters'][0]['has_default']);
        self::assertSame(0, SnapshotDefaultFixture::$constructed);
    }

    public function test_stdio_reassembles_fragmented_requests_and_recovers_after_oversize(): void
    {
        $transport = new class('test') extends StdioTransport
        {
            /** @var list<string> */
            public array $messages = [];

            public function send(string $message, ?string $sessionId = null): void
            {
                $this->messages[] = $message;
            }
        };
        $server = new ArchitectServer($transport);
        $server->start();
        $server->handle('{"jsonrpc":"2.0","id":7,"method":"pi');
        self::assertSame([], $transport->messages);
        $server->handle("ng\"}\n");
        self::assertSame(7, json_decode($transport->messages[0], true, flags: JSON_THROW_ON_ERROR)['id']);

        $server->handle(str_repeat('x', 16_777_217));
        self::assertSame(-32600, json_decode($transport->messages[1], true, flags: JSON_THROW_ON_ERROR)['error']['code']);
        $server->handle("remaining data\n");
        $server->handle("{\"jsonrpc\":\"2.0\",\"id\":8,\"method\":\"ping\"}\n");
        self::assertCount(3, $transport->messages);
        self::assertSame(8, json_decode($transport->messages[2], true, flags: JSON_THROW_ON_ERROR)['id']);

        $ping = '{"jsonrpc":"2.0","id":9,"method":"ping"}';
        $line = $ping.str_repeat(' ', 16_777_216 - strlen($ping) - 1)."\n";
        $server->handle($line);
        self::assertSame(9, json_decode($transport->messages[3], true, flags: JSON_THROW_ON_ERROR)['id']);
    }
}

final class SnapshotDefaultFixture
{
    public static int $constructed = 0;

    public function __construct()
    {
        self::$constructed++;
    }

    public function example(self $value = new self): void {}
}
