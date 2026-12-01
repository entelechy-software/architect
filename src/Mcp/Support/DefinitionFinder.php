<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use Entelechy\Architect\Content\Contracts\ProvidesContentDefinition;
use Entelechy\Architect\Contracts\ArchitectDefinitionProvider;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Navigator\Contracts\ProvidesNavigatorDefinition;
use Entelechy\Architect\Panels\Contracts\ProvidesDashboardDefinition;
use Entelechy\Architect\Stats\Contracts\ProvidesStatDefinition;
use Entelechy\Architect\Supersearch\Contracts\ProvidesSupersearchDefinition;
use Entelechy\Architect\Support\DefinitionClassScanner;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Toolbar\Contracts\ProvidesToolbarDefinition;
use InvalidArgumentException;
use ReflectionClass;
use Throwable;

/**
 * Finds the definition classes in the host application. A definition is any class
 * implementing one of the Provides*Definition contracts (the same rule the engines
 * and `architect:doctor` use), so it works wherever the app keeps them, not only
 * under app/Modules.
 */
final class DefinitionFinder
{
    /** @var array<string, class-string<ArchitectDefinitionProvider>> definition type => contract */
    public const CONTRACTS = [
        'table' => ProvidesTableDefinition::class,
        'form' => ProvidesFormDefinition::class,
        'wizard' => ProvidesWizardDefinition::class,
        'content' => ProvidesContentDefinition::class,
        'stats' => ProvidesStatDefinition::class,
        'dashboard' => ProvidesDashboardDefinition::class,
        'toolbar' => ProvidesToolbarDefinition::class,
        'supersearch' => ProvidesSupersearchDefinition::class,
        'navigation' => ProvidesNavigatorDefinition::class,
    ];

    /** @var array<string, string> accepted spellings => canonical type */
    public const ALIASES = [
        'panel' => 'dashboard',
        'panels' => 'dashboard',
        'stat' => 'stats',
        'navigator' => 'navigation',
        'nav' => 'navigation',
        'tabs' => 'navigation',
    ];

    public function __construct(private readonly DefinitionClassScanner $scanner = new DefinitionClassScanner) {}

    /** @return list<string> */
    public static function types(): array
    {
        return array_keys(self::CONTRACTS);
    }

    public static function normaliseType(?string $type): ?string
    {
        if ($type === null || trim($type) === '') {
            return null;
        }

        $type = strtolower(trim($type));
        $type = self::ALIASES[$type] ?? $type;

        return isset(self::CONTRACTS[$type]) ? $type : null;
    }

    /** @return list<string> directories searched */
    public function paths(): array
    {
        $configured = config('architect.mcp.definition_paths', []);
        if ($configured === []) {
            $configured = config('architect.doctor.discovery.paths', []);
        }
        if (! is_array($configured)) {
            throw new InvalidArgumentException('Definition discovery paths must be an array of existing directories.');
        }
        foreach ($configured as $path) {
            if (! is_string($path) || $path === '' || ! is_dir($path)) {
                throw new InvalidArgumentException('Definition discovery paths must be non-empty existing directories.');
            }
        }

        return $configured !== [] ? array_values($configured) : [app_path()];
    }

    /**
     * @return list<array{class: string, type: string, module: string|null, file: string|null}>
     */
    public function find(?string $type = null): array
    {
        $type = self::normaliseType($type);
        $classes = array_unique(array_merge(
            $this->scanner->findClassesWithMethod($this->paths(), 'definition'),
            $this->scanner->findClassesWithMethod($this->paths(), 'build'),
        ));

        $found = [];

        foreach ($classes as $class) {
            $classType = $this->typeOf($class);

            if ($classType === null || ($type !== null && $classType !== $type)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract() || $reflection->isInterface()) {
                continue;
            }

            $file = $reflection->getFileName() ?: null;

            $found[] = [
                'class' => $class,
                'type' => $classType,
                'module' => $this->moduleOf($file),
                'file' => $file !== null ? $this->relative($file) : null,
            ];
        }

        usort($found, static fn (array $a, array $b): int => [$a['type'], $a['class']] <=> [$b['type'], $b['class']]);

        return $found;
    }

    /**
     * Classes exposing a static definition()/build() without a Provides*Definition contract: the
     * engines cannot resolve them.
     *
     * @return list<string>
     */
    public function unmarked(): array
    {
        $classes = array_unique(array_merge(
            $this->scanner->findClassesWithMethod($this->paths(), 'definition'),
            $this->scanner->findClassesWithMethod($this->paths(), 'build'),
        ));

        return array_values(array_filter($classes, fn (string $class): bool => $this->typeOf($class) === null && ! (new ReflectionClass($class))->isAbstract()));
    }

    /** @param  class-string|string  $class */
    public function typeOf(string $class): ?string
    {
        foreach (self::CONTRACTS as $type => $contract) {
            if (is_subclass_of($class, $contract)) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Resolves a class name to a loadable definition class, or says why not.
     *
     * @return array{0: class-string<ArchitectDefinitionProvider>|null, 1: string|null} [class, error]
     */
    public function resolve(string $fqcn): array
    {
        $fqcn = ltrim(trim($fqcn), '\\');

        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $fqcn)) {
            return [null, 'Not a valid fully-qualified class name.'];
        }

        try {
            if (! class_exists($fqcn)) {
                return [null, "Class [{$fqcn}] was not found (is it autoloadable?)."];
            }
        } catch (Throwable $e) {
            return [null, "Class [{$fqcn}] could not be loaded: ".$e->getMessage()];
        }

        if (! is_subclass_of($fqcn, ArchitectDefinitionProvider::class)) {
            return [null, "Class [{$fqcn}] is not an Architect definition: it must implement one of the Provides*Definition contracts (".implode(', ', array_map(static fn (string $c): string => (new ReflectionClass($c))->getShortName(), self::CONTRACTS)).').'];
        }

        return [$fqcn, null];
    }

    private function moduleOf(?string $file): ?string
    {
        if ($file !== null && preg_match('#/Modules/([^/]+)/#', $file, $m)) {
            return $m[1];
        }

        return null;
    }

    private function relative(string $file): string
    {
        $base = rtrim(base_path(), '/').'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }
}
