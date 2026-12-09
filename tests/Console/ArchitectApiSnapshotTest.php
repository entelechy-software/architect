<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Console;

use Entelechy\Architect\Mcp\ArchitectServer;
use Entelechy\Architect\Mcp\Support\ApiSnapshots;
use Entelechy\Architect\Mcp\Support\ApiUsage;
use Entelechy\Architect\Mcp\Support\DefinitionFinder;
use Entelechy\Architect\Mcp\Support\Introspector;
use Entelechy\Architect\Mcp\Tools\ArchitectApiCompareTool;
use Entelechy\Architect\Mcp\Tools\ArchitectApiSnapshotTool;
use Entelechy\Architect\Queues\QueuedWorkException;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Artisan;
use InvalidArgumentException;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Mcp\Server\Transport\StdioTransport;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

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
        self::assertSame(2, Artisan::call('architect:api-snapshot', ['--class' => [TableBuilder::class], '--schema' => '4']));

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
        self::assertSame(1, $report['guidance_version']);
        self::assertStringContainsString('no replacement is inferred', $report['changes'][2]['guidance']);
        self::assertStringContainsString('static or instance', $report['changes'][4]['guidance']);
        self::assertSame(['legacy'], array_column($report['current_deprecations'], 'method'));
        self::assertStringContainsString('does not identify a replacement', $report['current_deprecations'][0]['guidance']);
        self::assertCount(2, $report['unavailable_classes']);
        self::assertFalse($report['unavailable_classes'][1]['before']);
        self::assertTrue($report['unavailable_classes'][1]['after']);
        self::assertStringContainsString('signatures, constructors', $report['notice']);
        self::assertSame($beforeHash, hash_file('sha256', $before));
        self::assertSame($afterHash, hash_file('sha256', $after));

        ArchitectServer::tool(ArchitectApiCompareTool::class, [
            'before_json' => file_get_contents($before),
            'after_json' => file_get_contents($after),
        ])->assertOk()->assertSee(['method_removed', 'deprecation_added', 'unavailable_classes', 'current_deprecations', 'guidance']);
        ArchitectServer::tool(ArchitectApiCompareTool::class, ['before_json' => '{}', 'after_json' => '{}'])->assertHasErrors();
    }

    public function test_current_deprecations_include_unchanged_methods_and_available_new_classes(): void
    {
        $snapshots = new ApiSnapshots;
        $current = $snapshots->readFile(__DIR__.'/../Fixtures/api-snapshots/after.json');
        $current['classes'][2]['methods'][0]['deprecated'] = true;
        $before = $current;
        $before['classes'][2]['available'] = false;
        $before['classes'][2]['methods'] = [];

        $report = $snapshots->compare($before, $current);

        self::assertSame([], $report['changes']);
        self::assertSame(['legacy', 'someMethod'], array_column($report['current_deprecations'], 'method'));
        self::assertSame('Entelechy\\Architect\\Fixtures\\Unknown', $report['unavailable_classes'][1]['class']);
    }

    public function test_json_commands_preserve_output_when_console_style_transforms_messages(): void
    {
        $buffer = new BufferedOutput;
        $style = new class(new ArrayInput([]), $buffer) extends OutputStyle
        {
            public function write(string|iterable $messages, bool $newline = false, int $options = 0): void
            {
                parent::write('corrupted', $newline, $options);
            }
        };
        $commands = [
            ['architect:discover', ['kind' => 'docs', '--all' => true]],
            ['architect:api-snapshot', ['--class' => [TableBuilder::class]]],
            ['architect:api-compare', [
                'before' => __DIR__.'/../Fixtures/api-snapshots/before.json',
                'after' => __DIR__.'/../Fixtures/api-snapshots/after.json',
            ]],
        ];
        foreach ($commands as [$command, $arguments]) {
            self::assertSame(0, Artisan::call($command, $arguments, $style));
            self::assertIsArray(json_decode($buffer->fetch(), true, flags: JSON_THROW_ON_ERROR));
        }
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
        $unsupported['schema_version'] = 4;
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
        self::assertStringContainsString('named arguments', $report['changes'][0]['guidance']);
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
        $method = new \ReflectionMethod(SnapshotDefaultFixture::class, 'example');
        $signatureMethod = new \ReflectionMethod(ApiSnapshots::class, 'signature');
        $signature = $signatureMethod->invoke(new ApiSnapshots, $method);
        self::assertTrue($signature['parameters'][0]['has_default']);
        self::assertSame(0, SnapshotDefaultFixture::$constructed);
        $schemaThree = $signatureMethod->invoke(new ApiSnapshots, $method, 3);
        self::assertSame('new self', $schemaThree['parameters'][0]['default_expression']);
        self::assertSame("['values' => [1, 2], 'text' => 'a,b']", $schemaThree['parameters'][1]['default_expression']);
        self::assertSame('PHP_INT_MAX', $schemaThree['parameters'][2]['default_expression']);
        self::assertSame(0, SnapshotDefaultFixture::$constructed);
        $display = (new Introspector)->signature(new \ReflectionMethod(SnapshotDefaultFixture::class, 'example'));
        self::assertSame(0, SnapshotDefaultFixture::$constructed);
        self::assertStringContainsString('new self', $display);
        self::assertStringContainsString("array &\$settings = ['values' => [1, 2], 'text' => 'a,b']", $display);
        self::assertStringContainsString('PHP_INT_MAX', $display);
        $variadic = (new Introspector)->signature(new \ReflectionMethod(SnapshotDefaultFixture::class, 'variadic'));
        self::assertStringContainsString('string &...$values', $variadic);
        $aliased = (new Introspector)->signature(new \ReflectionMethod(SnapshotDefaultFixture::class, 'aliased'));
        self::assertStringContainsString("['x', 'y']", $aliased);
        $internal = (new Introspector)->describe(QueuedWorkException::class);
        self::assertStringContainsString('[internal default unavailable]', $internal['constructor']);
    }

    public function test_schema_three_captures_constructors_and_round_trips_through_cli_and_mcp(): void
    {
        $snapshots = new ApiSnapshots;
        $missing = 'Entelechy\\Architect\\MissingExample';
        $classes = [ApiUsage::class, DefinitionFinder::class, QueuedWorkException::class, TableBuilder::class, $missing];
        $snapshot = $snapshots->capture($classes, 3);
        self::assertSame($snapshot, $snapshots->fromJson(json_encode($snapshot, JSON_THROW_ON_ERROR)));
        $entries = array_column($snapshot['classes'], null, 'class');
        self::assertNull($entries[$missing]['constructor']);
        self::assertSame(['kind' => 'none'], $entries[ApiUsage::class]['constructor']);
        self::assertSame(['kind' => 'external', 'declared_in' => 'Exception', 'visibility' => 'public'], $entries[QueuedWorkException::class]['constructor']);
        self::assertSame('package', $entries[TableBuilder::class]['constructor']['kind']);
        self::assertSame('private', $entries[TableBuilder::class]['constructor']['visibility']);
        self::assertSame(TableBuilder::class, $entries[TableBuilder::class]['constructor']['signature']['declared_in']);
        self::assertSame('new DefinitionClassScanner', $entries[DefinitionFinder::class]['constructor']['signature']['parameters'][0]['default_expression']);
        self::assertSame(0, Artisan::call('architect:api-snapshot', ['--class' => $classes, '--schema' => '3']));
        self::assertSame($snapshot, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
        ArchitectServer::tool(ArchitectApiSnapshotTool::class, ['classes' => [TableBuilder::class], 'schema_version' => 3])
            ->assertOk()->assertSee(['default_expression', 'constructor']);
    }

    public function test_schema_three_compares_and_validates_defaults_and_constructors(): void
    {
        $snapshots = new ApiSnapshots;
        $beforePath = __DIR__.'/../Fixtures/api-snapshots/defaults-before.json';
        $afterPath = __DIR__.'/../Fixtures/api-snapshots/defaults-after.json';
        $before = $snapshots->readFile($beforePath);
        $after = $snapshots->readFile($afterPath);
        $report = $snapshots->compare($before, $after);
        self::assertSame(['constructor_changed', 'signature_changed'], array_column($report['changes'], 'change'));
        self::assertSame('public', $report['changes'][0]['before']['visibility']);
        self::assertSame('protected', $report['changes'][0]['after']['visibility']);
        self::assertSame('true', $report['changes'][1]['before']['parameters'][0]['default_expression']);
        self::assertSame('false', $report['changes'][1]['after']['parameters'][0]['default_expression']);
        self::assertStringContainsString('lexically', $report['notice']);
        self::assertSame(0, Artisan::call('architect:api-compare', ['before' => $beforePath, 'after' => $afterPath]));
        self::assertSame($report, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
        ArchitectServer::tool(ArchitectApiCompareTool::class, [
            'before_json' => file_get_contents($beforePath),
            'after_json' => file_get_contents($afterPath),
        ])->assertOk()->assertSee(['constructor_changed', 'signature_changed']);

        $mutations = [
            static function (&$snapshot): void {
                unset($snapshot['classes'][0]['constructor']);
            },
            static function (&$snapshot): void {
                $snapshot['classes'][0]['constructor'] = null;
            },
            static function (&$snapshot): void {
                $snapshot['classes'][0]['constructor']['visibility'] = 'invalid';
            },
            static function (&$snapshot): void {
                $snapshot['classes'][0]['constructor']['kind'] = 'invalid';
            },
            static function (&$snapshot): void {
                unset($snapshot['classes'][0]['constructor']['signature']);
            },
            static function (&$snapshot): void {
                unset($snapshot['classes'][0]['methods'][0]['signature']['parameters'][0]['default_expression']);
            },
            static function (&$snapshot): void {
                $snapshot['classes'][0]['methods'][0]['signature']['parameters'][0]['default_expression'] = ' ';
            },
            static function (&$snapshot): void {
                $snapshot['classes'][0]['methods'][0]['signature']['parameters'][0]['has_default'] = false;
            },
            static function (&$snapshot): void {
                $snapshot['classes'][0]['available'] = false;
                $snapshot['classes'][0]['methods'] = [];
            },
            static function (&$snapshot): void {
                $snapshot['classes'][0]['constructor'] = ['kind' => 'external', 'declared_in' => TableBuilder::class, 'visibility' => 'public'];
            },
        ];
        foreach ($mutations as $mutate) {
            $invalid = $before;
            $mutate($invalid);
            try {
                $snapshots->fromJson(json_encode($invalid, JSON_THROW_ON_ERROR));
                self::fail('Malformed schema 3 snapshots must fail.');
            } catch (InvalidArgumentException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
        $legacy = $snapshots->readFile(__DIR__.'/../Fixtures/api-snapshots/signature-before.json');
        try {
            $snapshots->compare($legacy, $before);
            self::fail('Different snapshot schemas must not be compared.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('same schema', $exception->getMessage());
        }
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
    use SnapshotDefaultTrait {
        original as aliased;
    }

    public static int $constructed = 0;

    public function __construct()
    {
        self::$constructed++;
    }

    public function example(
        #[\SensitiveParameter] self $value = new self,
        array &$settings = ['values' => [1, 2], 'text' => 'a,b'],
        int $limit = PHP_INT_MAX,
    ): void {}

    public function variadic(string &...$values): void {}
}

trait SnapshotDefaultTrait
{
    public function original(array $value = ['x', 'y']): void {}
}
