<?php

declare(strict_types=1);

namespace Entelechy\Architect\Console\Commands;

use Composer\InstalledVersions;
use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Mcp\Support\ControlCatalogue;
use Entelechy\Architect\Mcp\Support\DocsLibrary;
use Entelechy\Architect\Mcp\Support\ExampleCatalogue;
use Entelechy\Architect\Mcp\Support\FeatureCatalogue;
use Entelechy\Architect\Mcp\Support\Introspector;
use Entelechy\Architect\Mcp\Support\MetadataCatalogue;
use Entelechy\Architect\Mcp\Support\StyleCatalogue;
use Entelechy\Architect\Support\Doctor\DoctorChecks;
use Illuminate\Console\Command;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

final class ArchitectDiscoverCommand extends Command
{
    protected $signature = 'architect:discover
        {kind : components, features, fields, class, docs, tokens, hooks, examples, metadata or doctor}
        {--filter= : Filter components, features, fields, tokens, hooks or examples}
        {--maturity= : Filter fields by stable, beta, experimental or planned maturity}
        {--class= : Package class to inspect}
        {--query= : Search packaged documentation}
        {--page= : Read a documentation page by slug}
        {--section= : Read a section within a documentation page}
        {--all : Export all packaged HTML documentation as JSON}
        {--example= : Read a packaged example by ID}';

    protected $description = 'Discover installed Architect APIs and documentation offline as JSON.';

    public function handle(ComponentCatalogue $components, Introspector $api, DocsLibrary $docs, ControlRegistry $controls, StyleCatalogue $styles, ExampleCatalogue $examples, MetadataCatalogue $metadata): int
    {
        $kind = $this->argument('kind');
        $filter = $this->option('filter');
        $maturity = $this->option('maturity');
        $class = $this->option('class');
        $query = $this->option('query');
        $page = $this->option('page');
        $section = $this->option('section');
        $all = $this->option('all');
        $example = $this->option('example');

        if (! in_array($kind, ['components', 'features', 'fields', 'class', 'docs', 'tokens', 'hooks', 'examples', 'metadata', 'doctor'], true)
            || ($filter !== null && (! in_array($kind, ['components', 'features', 'fields', 'tokens', 'hooks', 'examples', 'metadata'], true) || trim($filter) === ''))
            || ($example !== null && ($kind !== 'examples' || trim($example) === '' || $filter !== null))
            || ($maturity !== null && ($kind !== 'fields' || ! in_array($maturity, ['stable', 'beta', 'experimental', 'planned'], true)))
            || ($class !== null && $kind !== 'class')
            || (($query !== null || $page !== null || $section !== null) && $kind !== 'docs')
            || ($all && ($kind !== 'docs' || $query !== null || $page !== null || $section !== null))
            || ($query !== null && ($page !== null || trim($query) === ''))
            || ($page !== null && trim($page) === '')
            || ($section !== null && ($page === null || trim($section) === ''))) {
            $this->error('Invalid kind or options. Use components, features, fields, class, docs, tokens, hooks, examples, metadata or doctor; see --help.');

            return self::INVALID;
        }

        $result = null;
        $exit = self::SUCCESS;
        if ($kind === 'components') {
            $matches = static fn (array $item): bool => $filter === null || stripos($item['tag'], $filter) !== false;
            $result = [
                'livewire' => array_values(array_filter($components->livewire(), $matches)),
                'blade' => array_values(array_filter($components->blade(), $matches)),
            ];
        } elseif ($kind === 'features') {
            $result = (object) array_filter(FeatureCatalogue::areas(), static fn (array $area, string $key): bool => $filter === null || stripos($key.' '.$area['title'].' '.$area['summary'], $filter) !== false,
                ARRAY_FILTER_USE_BOTH,
            );
        } elseif ($kind === 'fields') {
            $fields = (new ControlCatalogue)->fields($controls, $filter ?? '', $maturity ?? '');
            $result = ['fields' => $fields, 'total' => count($fields)];
        } elseif ($kind === 'class') {
            if ($class === null || ! Introspector::isPackageClass($class)
                || (! class_exists($class) && ! interface_exists($class) && ! trait_exists($class) && ! enum_exists($class))) {
                $this->error('Provide an existing Architect package class using --class.');

                return self::INVALID;
            }
            $result = $api->describe($class);
        } elseif ($kind === 'docs') {
            if (! $docs->available()) {
                $this->error('Packaged documentation or the PHP DOM extension is unavailable: '.$docs->directory());

                return self::FAILURE;
            }
            if ($all) {
                try {
                    $result = $docs->export();
                } catch (RuntimeException $exception) {
                    $this->error($exception->getMessage());

                    return self::FAILURE;
                }
            } elseif ($query !== null) {
                $result = ['query' => $query, 'results' => $docs->search($query)];
            } elseif ($page !== null) {
                $text = $docs->markdown($page, $section);
                if ($text === null) {
                    $this->error('Documentation page or section not found.');

                    return self::FAILURE;
                }
                $result = ['page' => $page, 'section' => $section, 'markdown' => $text];
            } else {
                $result = ['pages' => $docs->index()];
            }
        } elseif ($kind === 'examples') {
            try {
                if ($example !== null) {
                    $item = $examples->find($example);
                    if ($item === null) {
                        $this->error('Example not found.');

                        return self::FAILURE;
                    }
                    $result = ['schema_version' => 1, ...$item];
                } else {
                    $items = $examples->index($filter ?? '');
                    $result = ['schema_version' => 1, 'examples' => $items, 'total' => count($items)];
                }
            } catch (RuntimeException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        } elseif ($kind === 'metadata') {
            try {
                $result = $metadata->export($controls, $filter ?? '');
            } catch (RuntimeException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        } elseif ($kind === 'tokens' || $kind === 'hooks') {
            try {
                $result = $styles->discover($kind, $filter ?? '');
            } catch (RuntimeException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        } else {
            $result = (new DoctorChecks($controls))->run();
            foreach ($result as $check) {
                if ($check['findings'] !== []) {
                    $exit = self::FAILURE;
                }
            }
        }

        $payload = [
            'package_version' => InstalledVersions::isInstalled('entelechy/architect') ? InstalledVersions::getPrettyVersion('entelechy/architect') : null,
            'source' => 'installed package; bundled documentation may lag the source',
            'kind' => $kind,
            'result' => $result,
        ];
        $this->output->getOutput()->write(json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL, false, OutputInterface::OUTPUT_RAW);

        return $exit;
    }
}
