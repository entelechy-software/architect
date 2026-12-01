<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use Entelechy\Architect\ArchitectServiceProvider;
use ReflectionClass;

/**
 * The Livewire and Blade components Architect registers, with the parameters a view
 * must pass. Livewire aliases are read from the service provider's own registration
 * calls, so this stays correct when a component is added or renamed.
 */
final class ComponentCatalogue
{
    public function __construct(private readonly Introspector $introspector = new Introspector) {}

    /**
     * @return list<array{tag: string, alias: string, class: string, summary: string, mount: string}>
     */
    public function livewire(): array
    {
        $source = (string) file_get_contents((string) (new ReflectionClass(ArchitectServiceProvider::class))->getFileName());

        preg_match_all('/^use\s+([^;]+?)(?:\s+as\s+(\w+))?;/m', $source, $uses, PREG_SET_ORDER);

        $imports = [];

        foreach ($uses as $use) {
            $parts = explode('\\', $use[1]);
            $imports[$use[2] ?? end($parts)] = $use[1];
        }

        preg_match_all("/Livewire::component\(\s*'([^']+)'\s*,\s*([A-Za-z0-9_\\\\]+)::class/s", $source, $matches, PREG_SET_ORDER);

        $components = [];

        foreach ($matches as $match) {
            $class = $imports[$match[2]] ?? $match[2];
            $reflection = class_exists($class) ? new ReflectionClass($class) : null;
            $mount = $reflection !== null && $reflection->hasMethod('mount')
                ? $this->introspector->signature($reflection->getMethod('mount'))
                : 'mount()';

            $components[] = [
                'tag' => '<livewire:'.$match[1].' />',
                'alias' => $match[1],
                'class' => $class,
                'summary' => $reflection !== null ? $this->introspector->summary($reflection->getDocComment()) : '',
                'mount' => $mount,
            ];
        }

        usort($components, static fn (array $a, array $b): int => strcmp($a['alias'], $b['alias']));

        return $components;
    }

    /**
     * Class-backed and anonymous <x-architect::*> Blade components.
     *
     * @return list<array{tag: string, kind: string, source: string}>
     */
    public function blade(): array
    {
        $root = Introspector::packageRoot();
        $components = [];

        foreach (glob($root.'/src/View/Components/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            $components[] = [
                'tag' => '<x-architect::'.strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name)).'>',
                'kind' => 'class',
                'source' => 'src/View/Components/'.$name.'.php',
            ];
        }

        $viewRoot = $root.'/resources/views/components';

        if (is_dir($viewRoot)) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($viewRoot, \FilesystemIterator::SKIP_DOTS));

            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if (! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }

                $relative = substr($file->getPathname(), strlen($viewRoot) + 1, -10);
                $name = str_replace('/', '.', $relative);
                $components[] = [
                    'tag' => '<x-architect::'.$name.'>',
                    'kind' => 'anonymous',
                    'source' => 'resources/views/components/'.$relative.'.blade.php',
                ];
            }
        }

        usort($components, static fn (array $a, array $b): int => strcmp($a['tag'], $b['tag']));

        return $components;
    }
}
