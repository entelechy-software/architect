<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Console;

use Entelechy\Architect\Mcp\Support\DocsLibrary;
use Entelechy\Architect\Mcp\Support\ExampleCatalogue;
use Entelechy\Architect\Mcp\Support\StyleCatalogue;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;

final class ArchitectDiscoverCommandTest extends TestCase
{
    public function test_discovers_components_and_public_api_without_mcp_server(): void
    {
        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'components', '--filter' => 'navigator-layout']));
        $data = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('components', $data['kind']);
        self::assertSame('<x-architect::navigator-layout>', $data['result']['blade'][0]['tag']);
        self::assertSame([], $data['result']['livewire']);

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'class', '--class' => TableBuilder::class]));
        $data = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(TableBuilder::class, $data['result']['class']);
        self::assertContains('column', array_column($data['result']['methods'], 'name'));

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'fields', '--filter' => 'currency']));
        $data = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertContains('currency', array_column($data['result']['fields'], 'key'));
    }

    public function test_searches_and_reads_bundled_docs_offline(): void
    {
        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'docs', '--query' => 'navigator-layout']));
        $data = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertNotEmpty($data['result']['results']);

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'docs', '--page' => 'architect-navigation', '--section' => 'link-navigator']));
        $data = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertStringContainsString('navigator-layout', $data['result']['markdown']);
    }

    public function test_features_and_doctor_return_structured_results(): void
    {
        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'features', '--filter' => 'unlikely-to-match-an-area']));
        $data = json_decode(Artisan::output(), flags: JSON_THROW_ON_ERROR);
        self::assertSame([], get_object_vars($data->result));

        config()->set('architect.focus_ring.color', 'not a colour');
        self::assertSame(1, Artisan::call('architect:discover', ['kind' => 'doctor']));
        $data = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertNotEmpty(array_filter($data['result'], static fn (array $check): bool => $check['findings'] !== []));
    }

    public function test_discovers_source_tokens_and_documented_hooks(): void
    {
        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'tokens', '--filter' => 'FONT-FAMILY-MONO']));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result'];
        self::assertSame(1, $result['schema_version']);
        self::assertSame(1, $result['total']);
        self::assertSame("ui-monospace, 'Cascadia Code', monospace", $result['tokens'][0]['default']);
        self::assertStringContainsString('not computed', $result['scope']);
        self::assertSame(hash_file('sha256', dirname(__DIR__, 2).'/resources/css/architect.css'), $result['source_sha256']);

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'tokens', '--filter' => 'unlikely-to-match']));
        self::assertSame([], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result']['tokens']);

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'hooks', '--filter' => 'density']));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result'];
        self::assertSame(2, $result['total']);
        self::assertStringContainsString('not an exhaustive', $result['scope']);
    }

    public function test_examples_are_searchable_readable_and_validate_options(): void
    {
        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'examples', '--filter' => 'RADIO']));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result'];
        self::assertSame(['single-choice'], array_column($result['examples'], 'id'));
        self::assertSame(1, $result['total']);

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'examples', '--example' => 'single-choice']));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result'];
        self::assertStringContainsString('<x-architect::choice-rail', $result['blade']);
        self::assertSame(hash('sha256', $result['blade']), $result['source_sha256']);
        self::assertSame(1, Artisan::call('architect:discover', ['kind' => 'examples', '--example' => '../.env']));
        self::assertSame(2, Artisan::call('architect:discover', ['kind' => 'examples', '--example' => 'single-choice', '--filter' => 'radio']));
        self::assertSame(2, Artisan::call('architect:discover', ['kind' => 'docs', '--example' => 'single-choice']));

        $this->app->instance(ExampleCatalogue::class, new ExampleCatalogue('/missing-architect-examples'));
        self::assertSame(1, Artisan::call('architect:discover', ['kind' => 'examples', '--example' => 'single-choice']));
        self::assertStringContainsString('unavailable', Artisan::output());
    }

    public function test_source_errors_are_reported(): void
    {
        $this->app->instance(StyleCatalogue::class, new StyleCatalogue('/missing-architect-stylesheet'));
        self::assertSame(1, Artisan::call('architect:discover', ['kind' => 'tokens']));
        self::assertStringContainsString('unavailable', Artisan::output());

        $path = tempnam(sys_get_temp_dir(), 'architect-css-');
        self::assertNotFalse($path);
        try {
            file_put_contents($path, ":root {\n --arch-example: url(\"data:text/plain;a/*b*/\"); /* comment */\n}\n");
            $catalogue = new StyleCatalogue($path);
            self::assertSame('url("data:text/plain;a/*b*/")', $catalogue->discover('tokens')['tokens'][0]['default']);

            file_put_contents($path, ":root {\n --arch-color: red;\n broken declaration;\n}\n");
            $this->app->instance(StyleCatalogue::class, $catalogue);
            self::assertSame(1, Artisan::call('architect:discover', ['kind' => 'tokens']));
            self::assertStringContainsString('Unsupported', Artisan::output());

            file_put_contents($path, ":root {\n --arch-color: red; /* unterminated\n}\n");
            self::assertSame(1, Artisan::call('architect:discover', ['kind' => 'tokens']));
            self::assertStringContainsString('Unsupported', Artisan::output());

            file_put_contents($path, ":root {\n --arch-color: red;\n --arch-color: blue;\n}\n");
            self::assertSame(1, Artisan::call('architect:discover', ['kind' => 'tokens']));
            self::assertStringContainsString('duplicate', Artisan::output());
        } finally {
            unlink($path);
        }
    }

    public function test_bad_arguments_and_missing_docs_fail_explicitly(): void
    {
        self::assertSame(2, Artisan::call('architect:discover', ['kind' => 'class', '--class' => \DateTime::class]));
        self::assertSame(2, Artisan::call('architect:discover', ['kind' => 'docs', '--query' => 'table', '--page' => 'architect-tables']));
        self::assertSame(2, Artisan::call('architect:discover', ['kind' => 'fields', '--maturity' => 'unknown']));
        self::assertSame(1, Artisan::call('architect:discover', ['kind' => 'docs', '--page' => '../.env']));
        $this->app->instance(DocsLibrary::class, new DocsLibrary('/missing-architect-docs'));
        self::assertSame(1, Artisan::call('architect:discover', ['kind' => 'docs']));
        self::assertStringContainsString('unavailable', Artisan::output());
    }
}
