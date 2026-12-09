<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use Entelechy\Architect\Architect;
use ReflectionClass;
use ReflectionEnum;
use ReflectionEnumBackedCase;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use RuntimeException;

/**
 * Reads the shipped package source with reflection so the MCP tools describe
 * what is actually there (class names, fluent methods, signatures) rather than a
 * hand-maintained list that goes stale.
 */
final class Introspector
{
    public const NAMESPACE_ROOT = 'Entelechy\\Architect\\';

    /** @var array<string, list<class-string>> */
    private array $scanCache = [];

    private SourceMethodDefaults $sourceDefaults;

    public function __construct()
    {
        $this->sourceDefaults = new SourceMethodDefaults;
    }

    public static function packageRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    public static function sourceRoot(): string
    {
        return self::packageRoot().'/src';
    }

    /** True when the class is part of the Architect package (and so safe to reflect on). */
    public static function isPackageClass(string $class): bool
    {
        return str_starts_with(ltrim($class, '\\'), self::NAMESPACE_ROOT);
    }

    /**
     * Every class, interface, trait and enum under a sub-namespace of the package,
     * found from the file tree (PSR-4) without executing anything but the autoloader.
     *
     * @return list<class-string>
     */
    public function classesIn(string $subNamespace = ''): array
    {
        $subNamespace = trim($subNamespace, '\\');

        if (isset($this->scanCache[$subNamespace])) {
            return $this->scanCache[$subNamespace];
        }

        $dir = self::sourceRoot().($subNamespace !== '' ? '/'.str_replace('\\', '/', $subNamespace) : '');
        $found = [];

        if (is_dir($dir)) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));

            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $relative = substr($file->getPathname(), strlen(self::sourceRoot()) + 1, -4);
                $class = self::NAMESPACE_ROOT.str_replace('/', '\\', $relative);

                if (class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class)) {
                    $found[] = $class;
                }
            }
        }

        sort($found);

        return $this->scanCache[$subNamespace] = $found;
    }

    /** @param  ReflectionClass<object>  $reflection */
    public function kind(ReflectionClass $reflection): string
    {
        return match (true) {
            $reflection->isInterface() => 'interface',
            $reflection->isTrait() => 'trait',
            $reflection->isEnum() => 'enum',
            $reflection->isAbstract() => 'abstract class',
            $reflection->isFinal() => 'final class',
            default => 'class',
        };
    }

    /**
     * One-line index entry for a class.
     *
     * @param  class-string  $class
     * @return array{class: string, short: string, kind: string, summary: string}
     */
    public function brief(string $class): array
    {
        $reflection = new ReflectionClass($class);

        return [
            'class' => $reflection->getName(),
            'short' => $reflection->getShortName(),
            'kind' => $this->kind($reflection),
            'summary' => $this->summary($reflection->getDocComment()),
        ];
    }

    /**
     * Full public API of a class: how to construct it, its static factories and its
     * public methods (with signatures), restricted to what the package itself declares
     * so Livewire/Eloquent plumbing does not drown out the Architect API.
     *
     * @param  class-string  $class
     * @return array<string, mixed>
     *
     * @throws ReflectionException
     */
    public function describe(string $class, bool $includeInherited = false): array
    {
        $reflection = new ReflectionClass($class);
        $parent = $reflection->getParentClass();

        $methods = ['static' => [], 'instance' => []];
        $returnsSelf = 0;

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor() || str_starts_with($method->getName(), '__')) {
                continue;
            }

            $declaring = $method->getDeclaringClass();

            if (! $includeInherited && ! self::isPackageClass($declaring->getName())) {
                continue;
            }

            $entry = [
                'name' => $method->getName(),
                'signature' => $this->signature($method),
                'summary' => $this->summary($method->getDocComment()),
            ];

            if ($declaring->getName() !== $reflection->getName()) {
                $entry['declared_in'] = $declaring->getName();
            }

            if ($method->isAbstract()) {
                $entry['abstract'] = true;
            }

            if (str_contains((string) $method->getDocComment(), '@deprecated')) {
                $entry['deprecated'] = true;
            }

            if ($this->returnsFluent($method, $reflection)) {
                $returnsSelf++;
            }

            $methods[$method->isStatic() ? 'static' : 'instance'][] = $entry;
        }

        $constructor = $reflection->getConstructor();
        $result = [
            'class' => $reflection->getName(),
            'kind' => $this->kind($reflection),
            'summary' => $this->summary($reflection->getDocComment()),
            'extends' => $parent ? $parent->getName() : null,
            'interfaces' => array_keys($reflection->getInterfaces()),
            'traits' => $reflection->getTraitNames(),
            'instantiable' => $reflection->isInstantiable(),
            'constructor' => $constructor !== null && $constructor->isPublic() ? $this->signature($constructor) : null,
            'constants' => $this->constants($reflection),
            'static_methods' => $methods['static'],
            'methods' => $methods['instance'],
            'fluent_methods' => $returnsSelf,
            'source_file' => str_replace(self::packageRoot().'/', '', (string) $reflection->getFileName()),
        ];

        if ($reflection->isEnum()) {
            $result['cases'] = $this->enumCases($class);
        }

        return $result;
    }

    /**
     * Factory methods on the `Architect` class: the front door to every subsystem.
     *
     * @return list<array{method: string, signature: string, summary: string, returns: string}>
     */
    public function entryPoints(): array
    {
        $reflection = new ReflectionClass(Architect::class);
        $entries = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_STATIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== Architect::class || $method->getName() === 'instance') {
                continue;
            }

            $returns = $method->getReturnType();

            $entries[] = [
                'method' => $method->getName(),
                'signature' => $this->signature($method),
                'summary' => $this->summary($method->getDocComment()),
                'returns' => $returns !== null ? $this->typeToString($returns) : 'mixed',
            ];
        }

        return $entries;
    }

    /** First paragraph of a docblock as plain text, without tags. */
    public function summary(string|false|null $doc, int $max = 360): string
    {
        if ($doc === false || $doc === null || $doc === '') {
            return '';
        }

        $lines = preg_split('/\R/', $doc) ?: [];
        $text = [];

        foreach ($lines as $line) {
            $line = trim(preg_replace('/^\s*(\/\*\*|\*\/|\*)\s?/', '', trim($line)) ?? '');

            if (str_starts_with($line, '@')) {
                break;
            }

            if ($line === '') {
                if ($text !== []) {
                    break;
                }

                continue;
            }

            $text[] = $line;
        }

        $summary = trim(preg_replace('/\s+/', ' ', implode(' ', $text)) ?? '');

        return mb_strlen($summary) > $max ? rtrim(mb_substr($summary, 0, $max - 1)).'…' : $summary;
    }

    public function signature(ReflectionMethod $method): string
    {
        $parameters = $method->getParameters();
        $hasDefaults = array_filter($parameters, static fn (ReflectionParameter $parameter): bool => $parameter->isDefaultValueAvailable()) !== [];
        $defaults = $hasDefaults ? $this->sourceDefaults->read($method) : [];
        $params = array_map(fn (ReflectionParameter $p): string => $this->parameter($p, $defaults), $parameters);
        $return = $method->getReturnType();

        return $method->getName().'('.implode(', ', $params).')'.($return !== null ? ': '.$this->typeToString($return) : '');
    }

    /** @param array<string, string> $defaults */
    private function parameter(ReflectionParameter $parameter, array $defaults): string
    {
        $out = '';

        if ($parameter->hasType()) {
            $out .= $this->typeToString($parameter->getType()).' ';
        }

        if ($parameter->isPassedByReference()) {
            $out .= '&';
        }

        if ($parameter->isVariadic()) {
            $out .= '...';
        }

        $out .= '$'.$parameter->getName();

        if ($parameter->isDefaultValueAvailable()) {
            if (! isset($defaults[$parameter->getName()]) || $defaults[$parameter->getName()] === '') {
                throw new RuntimeException("Cannot read source default for parameter \${$parameter->getName()}.");
            }
            $out .= ' = '.$defaults[$parameter->getName()];
        }

        return $out;
    }

    private function typeToString(?ReflectionType $type): string
    {
        if ($type === null) {
            return 'mixed';
        }

        // Drop the namespace on package classes to keep signatures readable; describe_class gives the full names.
        return (string) preg_replace('/\\\\?Entelechy\\\\Architect\\\\(?:[A-Za-z]+\\\\)*([A-Za-z]+)/', '$1', (string) $type);
    }

    /** @param  ReflectionClass<object>  $class */
    private function returnsFluent(ReflectionMethod $method, ReflectionClass $class): bool
    {
        $type = $method->getReturnType();

        if (! $type instanceof ReflectionNamedType) {
            return false;
        }

        return in_array($type->getName(), ['self', 'static', $class->getName()], true);
    }

    /**
     * @param  ReflectionClass<object>  $reflection
     * @return array<string, mixed>
     */
    private function constants(ReflectionClass $reflection): array
    {
        $constants = [];

        foreach ($reflection->getReflectionConstants() as $constant) {
            if (! $constant->isPublic() || $constant->isEnumCase()) {
                continue;
            }

            $value = $constant->getValue();
            $constants[$constant->getName()] = is_scalar($value) || $value === null || is_array($value) ? $value : gettype($value);
        }

        return $constants;
    }

    /** @return list<array{name: string, value: int|string|null}> */
    private function enumCases(string $class): array
    {
        if (! enum_exists($class)) {
            throw new \InvalidArgumentException("Class {$class} is not an enum.");
        }
        $enum = new ReflectionEnum($class);
        $cases = [];

        foreach ($enum->getCases() as $case) {
            $cases[] = [
                'name' => $case->getName(),
                'value' => $case instanceof ReflectionEnumBackedCase ? $case->getBackingValue() : null,
            ];
        }

        return $cases;
    }
}
