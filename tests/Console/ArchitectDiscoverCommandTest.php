<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Console;

use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Mcp\Support\BladePropMetadata;
use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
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

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'docs', '--page' => 'architect-mcp', '--section' => 'agent-workflow']));
        self::assertStringContainsString('Never silently rewrite', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result']['markdown']);
        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'docs', '--page' => 'architect-styling', '--section' => 'design-language']));
        self::assertStringContainsString('keyboard focus', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result']['markdown']);
    }

    public function test_exports_complete_packaged_html_with_source_hashes(): void
    {
        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'docs', '--all' => true]));
        $data = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $export = $data['result'];
        self::assertSame(1, $export['schema_version']);
        self::assertSame((new DocsLibrary)->slugs(), array_column($export['pages'], 'slug'));
        foreach ($export['pages'] as $page) {
            $path = dirname(__DIR__, 2).'/resources/mcp/docs/'.$page['slug'].'.html';
            self::assertSame(file_get_contents($path), $page['html']);
            self::assertSame(hash_file('sha256', $path), $page['sha256']);
        }
        self::assertSame(2, Artisan::call('architect:discover', ['kind' => 'docs', '--all' => true, '--page' => 'architect-mcp']));
        self::assertSame(2, Artisan::call('architect:discover', ['kind' => 'features', '--all' => true]));
        $this->app->instance(DocsLibrary::class, new DocsLibrary(__DIR__.'/../Fixtures/lang'));
        self::assertSame(1, Artisan::call('architect:discover', ['kind' => 'docs', '--all' => true]));
        self::assertStringContainsString('no HTML pages', Artisan::output());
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
        self::assertSame(2, $result['schema_version']);
        self::assertGreaterThanOrEqual(1, $result['total']);
        self::assertSame("ui-monospace, 'Cascadia Code', monospace", $result['tokens'][0]['default']);
        self::assertNotSame('', $result['tokens'][0]['scope']);
        self::assertStringContainsString('not computed', $result['scope']);
        self::assertSame(hash_file('sha256', dirname(__DIR__, 2).'/resources/css/architect.css'), $result['source_sha256']);

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'tokens', '--filter' => 'FONT-FAMILY-HEADING']));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result'];
        self::assertSame('var(--arch-font-family-sans)', $result['tokens'][0]['default']);

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'tokens', '--filter' => 'unlikely-to-match']));
        self::assertSame([], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result']['tokens']);

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'hooks', '--filter' => 'density']));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result'];
        self::assertSame(2, $result['total']);
        self::assertStringContainsString('not an exhaustive', $result['scope']);

        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/architect.css');
        self::assertIsString($css);
        self::assertStringContainsString('font-family: var(--arch-font-family-sans)', $css);
        self::assertStringContainsString('font-family: var(--arch-font-family-heading)', $css);
        foreach ((new StyleCatalogue)->discover('hooks')['hooks'] as $hook) {
            self::assertStringContainsString($hook['selector'], $css);
            self::assertNotNull((new DocsLibrary)->markdown(...explode('#', $hook['docs'], 2)));
        }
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

    public function test_metadata_exports_versioned_control_component_and_style_details_from_source(): void
    {
        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'metadata']));
        $metadata = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result'];
        self::assertSame(1, $metadata['schema_version']);
        self::assertNotEmpty($metadata['package_version']);
        self::assertStringContainsString('never evaluated', $metadata['source']);
        self::assertSame(count(app(ControlRegistry::class)->all()), count($metadata['controls']));
        self::assertSame(count((new ComponentCatalogue)->livewire()), count($metadata['components']['livewire']));
        self::assertSame(count((new ComponentCatalogue)->blade()), count($metadata['components']['blade']));
        $blade = array_column($metadata['components']['blade'], null, 'source');
        self::assertGreaterThan(50, count(array_filter($blade, static fn (array $component): bool => isset($component['props']) && $component['props'] !== [])));
        self::assertSame(
            ['name' => 'size', 'required' => false, 'type' => 'string', 'has_default' => true, 'default_expression' => "'standard'"],
            array_values(array_filter($blade['resources/views/components/media-viewer.blade.php']['props'], static fn (array $prop): bool => $prop['name'] === 'size'))[0],
        );
        self::assertNotEmpty($blade['resources/views/components/card.blade.php']['source_sha256']);
        foreach ($metadata['components']['livewire'] as $component) {
            $reflection = new \ReflectionClass($component['class']);
            self::assertSame(hash_file('sha256', $reflection->getFileName()), $component['source_sha256']);
            if ($component['mount_options'] !== null) {
                self::assertTrue($reflection->hasMethod($component['mount_options']['name']));
            }
        }
        foreach ($metadata['components']['blade'] as $component) {
            self::assertSame(hash_file('sha256', dirname(__DIR__, 2).'/'.$component['source']), $component['source_sha256']);
        }
        self::assertGreaterThan(0, $metadata['styles']['tokens']['total']);
        self::assertGreaterThan(0, $metadata['styles']['hooks']['total']);

        foreach ($metadata['controls'] as $control) {
            $reflection = new \ReflectionClass($control['class']);
            self::assertSame(hash_file('sha256', $reflection->getFileName()), $control['source_sha256']);
            $options = array_column($control['options'], null, 'name');
            foreach ($options as $name => $option) {
                self::assertTrue($reflection->hasMethod($name), "{$control['class']}::{$name}");
                $method = $reflection->getMethod($name);
                self::assertSame((string) $method->getReturnType(), $option['return_type']);
                self::assertSame(count($method->getParameters()), count($option['parameters']));
                foreach ($method->getParameters() as $index => $parameter) {
                    self::assertSame($parameter->getName(), $option['parameters'][$index]['name']);
                    self::assertSame($parameter->getType() === null ? null : (string) $parameter->getType(), $option['parameters'][$index]['type']);
                    self::assertSame($parameter->isDefaultValueAvailable(), $option['parameters'][$index]['has_default']);
                    if ($parameter->isDefaultValueAvailable()) {
                        self::assertNotSame('', $option['parameters'][$index]['default_expression']);
                    }
                }
            }
        }

        self::assertSame(0, Artisan::call('architect:discover', ['kind' => 'metadata', '--filter' => 'date']));
        self::assertNotEmpty(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['result']['controls']);
        self::assertSame(2, Artisan::call('architect:discover', ['kind' => 'metadata', '--class' => TableBuilder::class]));
    }

    public function test_blade_props_are_parsed_lexically_without_evaluating_defaults(): void
    {
        $parser = new BladePropMetadata;
        self::assertSame([
            ['name' => 'label', 'required' => true, 'type' => null, 'has_default' => false, 'default_expression' => null],
            ['name' => 'size', 'required' => false, 'type' => 'string', 'has_default' => true, 'default_expression' => "'standard'"],
            ['name' => 'enabled', 'required' => false, 'type' => 'bool', 'has_default' => true, 'default_expression' => 'true'],
            ['name' => 'items', 'required' => false, 'type' => 'array', 'has_default' => true, 'default_expression' => '[]'],
            ['name' => 'title', 'required' => false, 'type' => 'string', 'has_default' => true, 'default_expression' => "'a,b (c)'"],
        ], $parser->parse("@aware(['parent'])\n@props(['label', 'size' => 'standard', 'enabled' => true, 'items' => [], 'title' => 'a,b (c)'])"));
        self::assertSame([], $parser->parse('<div>{{ $attributes }}</div>'));
        try {
            $parser->parse('@props([\'label\' => \'unterminated])');
            self::fail('Malformed Blade @props must fail.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('end of a Blade @props', $exception->getMessage());
        }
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
