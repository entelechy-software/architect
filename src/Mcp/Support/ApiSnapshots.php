<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use Composer\InstalledVersions;
use InvalidArgumentException;
use JsonException;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * @phpstan-type ApiParameter array{name: string, type: ?string, by_reference: bool, variadic: bool, optional: bool, has_default: bool}
 * @phpstan-type ApiSignature array{declared_in: string, parameters: list<ApiParameter>, return_type: ?string, returns_reference: bool}
 * @phpstan-type ApiMethod array{name: string, static: bool, deprecated: bool, signature?: ApiSignature}
 * @phpstan-type ApiClass array{class: string, available: bool, methods: list<ApiMethod>}
 * @phpstan-type ApiSnapshot array{schema_version: int, package_version: ?string, package_reference: ?string, php_version: string, classes: list<ApiClass>}
 */
final class ApiSnapshots
{
    private const MAX_BYTES = 4_194_304;

    /**
     * @param  array<mixed>  $classes
     * @return ApiSnapshot
     */
    public function capture(array $classes, int $schemaVersion = 2): array
    {
        if (! array_is_list($classes) || count($classes) < 1 || count($classes) > 100) {
            throw new InvalidArgumentException('Select between 1 and 100 Architect classes.');
        }
        if (! in_array($schemaVersion, [1, 2], true)) {
            throw new InvalidArgumentException('API snapshot schema must be 1 or 2.');
        }
        if ((new ReflectionClass(self::class))->getDocComment() === false) {
            throw new RuntimeException('PHP doc comments are unavailable; API deprecation inventory cannot be captured.');
        }
        $entries = [];
        $seen = [];
        foreach ($classes as $class) {
            if (! is_string($class) || ! $this->validClass($class)) {
                throw new InvalidArgumentException('Class names must be fully qualified Architect package names.');
            }
            $key = strtolower($class);
            if (isset($seen[$key])) {
                throw new InvalidArgumentException('Class names must be unique.');
            }
            $seen[$key] = true;
            $methods = [];
            $exists = class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class);
            if ($exists) {
                $reflection = new ReflectionClass($class);
                $file = $reflection->getFileName();
                $sourceRoot = realpath(Introspector::sourceRoot());
                $sourceFile = $file === false ? false : realpath($file);
                if ($sourceRoot === false || $sourceFile === false || ! str_starts_with($sourceFile, $sourceRoot.DIRECTORY_SEPARATOR)) {
                    throw new RuntimeException("Class '{$class}' is not loaded from Architect package source.");
                }
                foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                    if ($method->isConstructor() || str_starts_with($method->getName(), '__')
                        || ! Introspector::isPackageClass($method->getDeclaringClass()->getName())) {
                        continue;
                    }
                    $declaringFile = $method->getDeclaringClass()->getFileName();
                    $declaringFile = $declaringFile === false ? false : realpath($declaringFile);
                    if ($declaringFile === false || ! str_starts_with($declaringFile, $sourceRoot.DIRECTORY_SEPARATOR)) {
                        throw new RuntimeException("Method '{$method->getName()}' is not declared in Architect package source.");
                    }
                    $entry = [
                        'name' => $method->getName(),
                        'static' => $method->isStatic(),
                        'deprecated' => str_contains((string) $method->getDocComment(), '@deprecated'),
                    ];
                    if ($schemaVersion === 2) {
                        $entry['signature'] = $this->signature($method);
                    }
                    $methods[] = $entry;
                }
                usort($methods, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
            }
            $entries[] = ['class' => $class, 'available' => $exists, 'methods' => $methods];
        }
        usort($entries, static fn (array $a, array $b): int => strcmp($a['class'], $b['class']));
        $installed = InstalledVersions::isInstalled('entelechy/architect');

        $snapshot = [
            'schema_version' => $schemaVersion,
            'package_version' => $installed ? InstalledVersions::getPrettyVersion('entelechy/architect') : null,
            'package_reference' => $installed ? InstalledVersions::getReference('entelechy/architect') : null,
            'php_version' => PHP_VERSION,
            'classes' => $entries,
        ];
        if (strlen(json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) + strlen(PHP_EOL) > self::MAX_BYTES) {
            throw new RuntimeException('API snapshot exceeds 4 MiB; select fewer classes.');
        }

        return $snapshot;
    }

    /** @return ApiSnapshot */
    public function readFile(string $path): array
    {
        if (! is_file($path) || ! is_readable($path) || ($json = file_get_contents($path, false, null, 0, self::MAX_BYTES + 1)) === false) {
            throw new RuntimeException("Cannot read snapshot file '{$path}'.");
        }

        return $this->fromJson($json);
    }

    /** @return ApiSnapshot */
    public function fromJson(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Snapshot exceeds the 4 MiB limit.');
        }
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Snapshot is not valid JSON.', previous: $exception);
        }
        if (! is_array($data) || ! in_array($data['schema_version'] ?? null, [1, 2], true)
            || ! array_key_exists('package_version', $data) || (! is_string($data['package_version']) && $data['package_version'] !== null)
            || ! array_key_exists('package_reference', $data) || (! is_string($data['package_reference']) && $data['package_reference'] !== null)
            || ! is_string($data['php_version'] ?? null) || trim($data['php_version']) === ''
            || ! is_array($data['classes'] ?? null) || ! array_is_list($data['classes'])
            || count($data['classes']) < 1 || count($data['classes']) > 100) {
            throw new InvalidArgumentException('Invalid or unsupported API snapshot.');
        }
        $classes = [];
        $seenClasses = [];
        foreach ($data['classes'] as $entry) {
            if (! is_array($entry) || ! is_string($entry['class'] ?? null) || ! $this->validClass($entry['class'])
                || ! is_bool($entry['available'] ?? null) || ! is_array($entry['methods'] ?? null)
                || ! array_is_list($entry['methods']) || (! $entry['available'] && $entry['methods'] !== [])) {
                throw new InvalidArgumentException('Invalid API snapshot class entry.');
            }
            $key = strtolower($entry['class']);
            if (isset($seenClasses[$key])) {
                throw new InvalidArgumentException('Duplicate class in API snapshot.');
            }
            $seenClasses[$key] = true;
            $methods = [];
            $seenMethods = [];
            foreach ($entry['methods'] as $method) {
                if (! is_array($method) || ! is_string($method['name'] ?? null)
                    || preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/D', $method['name']) !== 1
                    || str_starts_with($method['name'], '__') || ! is_bool($method['static'] ?? null)
                    || ! is_bool($method['deprecated'] ?? null)) {
                    throw new InvalidArgumentException('Invalid API snapshot method entry.');
                }
                $methodKey = strtolower($method['name']);
                if (isset($seenMethods[$methodKey])) {
                    throw new InvalidArgumentException('Duplicate method in API snapshot.');
                }
                $seenMethods[$methodKey] = true;
                $item = ['name' => $method['name'], 'static' => $method['static'], 'deprecated' => $method['deprecated']];
                if ($data['schema_version'] === 2) {
                    $item['signature'] = $this->validateSignature($method['signature'] ?? null);
                }
                $methods[] = $item;
            }
            usort($methods, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
            $classes[] = ['class' => $entry['class'], 'available' => $entry['available'], 'methods' => $methods];
        }
        usort($classes, static fn (array $a, array $b): int => strcmp($a['class'], $b['class']));

        return [
            'schema_version' => $data['schema_version'],
            'package_version' => $data['package_version'],
            'package_reference' => $data['package_reference'],
            'php_version' => $data['php_version'],
            'classes' => $classes,
        ];
    }

    /**
     * @param  ApiSnapshot  $before
     * @param  ApiSnapshot  $after
     * @return array<string, mixed>
     */
    public function compare(array $before, array $after): array
    {
        if ($before['schema_version'] !== $after['schema_version']) {
            throw new InvalidArgumentException('Snapshots must use the same schema; capture a schema 1 snapshot to compare with a schema 1 baseline.');
        }
        if (array_column($before['classes'], 'class') !== array_column($after['classes'], 'class')) {
            throw new InvalidArgumentException('Snapshots must cover the same selected class names.');
        }
        $changes = [];
        $unavailable = [];
        foreach ($before['classes'] as $index => $oldClass) {
            $newClass = $after['classes'][$index];
            $name = $oldClass['class'];
            if (! $oldClass['available'] || ! $newClass['available']) {
                $unavailable[] = ['class' => $name, 'before' => $oldClass['available'], 'after' => $newClass['available']];

                continue;
            }
            $oldMethods = array_column($oldClass['methods'], null, 'name');
            $newMethods = array_column($newClass['methods'], null, 'name');
            $names = array_unique([...array_keys($oldMethods), ...array_keys($newMethods)]);
            sort($names);
            foreach ($names as $method) {
                if (! isset($oldMethods[$method])) {
                    $changes[] = ['class' => $name, 'method' => $method, 'change' => 'method_added', 'after' => $newMethods[$method]];
                } elseif (! isset($newMethods[$method])) {
                    $changes[] = ['class' => $name, 'method' => $method, 'change' => 'method_removed', 'before' => $oldMethods[$method]];
                } else {
                    if ($oldMethods[$method]['static'] !== $newMethods[$method]['static']) {
                        $changes[] = ['class' => $name, 'method' => $method, 'change' => 'static_changed', 'before' => $oldMethods[$method]['static'], 'after' => $newMethods[$method]['static']];
                    }
                    if ($oldMethods[$method]['deprecated'] !== $newMethods[$method]['deprecated']) {
                        $changes[] = ['class' => $name, 'method' => $method, 'change' => $newMethods[$method]['deprecated'] ? 'deprecation_added' : 'deprecation_removed'];
                    }
                    if ($before['schema_version'] === 2) {
                        if (! isset($oldMethods[$method]['signature'], $newMethods[$method]['signature'])) {
                            throw new InvalidArgumentException('Schema 2 methods must include signatures.');
                        }
                        if ($oldMethods[$method]['signature'] !== $newMethods[$method]['signature']) {
                            $changes[] = ['class' => $name, 'method' => $method, 'change' => 'signature_changed', 'before' => $oldMethods[$method]['signature'], 'after' => $newMethods[$method]['signature']];
                        }
                    }
                }
            }
        }

        return [
            'schema_version' => $before['schema_version'],
            'before' => ['package_version' => $before['package_version'], 'package_reference' => $before['package_reference'], 'php_version' => $before['php_version']],
            'after' => ['package_version' => $after['package_version'], 'package_reference' => $after['package_reference'], 'php_version' => $after['php_version']],
            'changes' => $changes,
            'unavailable_classes' => $unavailable,
            'notice' => $before['schema_version'] === 1
                ? 'Review changes manually. Schema 1 compares public package-declared non-magic method names, static flags and docblock deprecations only; signatures, constructors, behavior, usage and non-docblock deprecations are not compared. Unavailable classes may be misspelled or not autoloadable.'
                : 'Review changes manually. Schema 2 compares public package-declared non-magic method signatures, but not default values, constructors, behavior, usage or non-docblock deprecations. Reflection output may differ across PHP versions. Unavailable classes may be misspelled or not autoloadable.',
        ];
    }

    /** @return ApiSignature */
    private function signature(ReflectionMethod $method): array
    {
        $parameters = [];
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $parameters[] = [
                'name' => $parameter->getName(),
                'type' => $type === null ? null : (string) $type,
                'by_reference' => $parameter->isPassedByReference(),
                'variadic' => $parameter->isVariadic(),
                'optional' => $parameter->isOptional(),
                'has_default' => $parameter->isDefaultValueAvailable(),
            ];
        }
        $returnType = $method->getReturnType();

        return [
            'declared_in' => $method->getDeclaringClass()->getName(),
            'parameters' => $parameters,
            'return_type' => $returnType === null ? null : (string) $returnType,
            'returns_reference' => $method->returnsReference(),
        ];
    }

    /** @return ApiSignature */
    private function validateSignature(mixed $signature): array
    {
        if (! is_array($signature) || ! is_string($signature['declared_in'] ?? null) || ! $this->validClass($signature['declared_in'])
            || ! is_array($signature['parameters'] ?? null) || ! array_is_list($signature['parameters'])
            || ! array_key_exists('return_type', $signature)
            || (! is_string($signature['return_type']) && $signature['return_type'] !== null)
            || (is_string($signature['return_type']) && trim($signature['return_type']) === '')
            || ! is_bool($signature['returns_reference'] ?? null)) {
            throw new InvalidArgumentException('Invalid API snapshot signature.');
        }
        $parameters = [];
        $seen = [];
        foreach ($signature['parameters'] as $parameter) {
            if (! is_array($parameter) || ! is_string($parameter['name'] ?? null)
                || preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/D', $parameter['name']) !== 1
                || ! array_key_exists('type', $parameter) || (! is_string($parameter['type']) && $parameter['type'] !== null)
                || (is_string($parameter['type']) && trim($parameter['type']) === '')
                || ! is_bool($parameter['by_reference'] ?? null) || ! is_bool($parameter['variadic'] ?? null)
                || ! is_bool($parameter['optional'] ?? null) || ! is_bool($parameter['has_default'] ?? null)
                || isset($seen[$parameter['name']])) {
                throw new InvalidArgumentException('Invalid API snapshot signature parameter.');
            }
            $seen[$parameter['name']] = true;
            $parameters[] = [
                'name' => $parameter['name'],
                'type' => $parameter['type'],
                'by_reference' => $parameter['by_reference'],
                'variadic' => $parameter['variadic'],
                'optional' => $parameter['optional'],
                'has_default' => $parameter['has_default'],
            ];
        }

        return [
            'declared_in' => $signature['declared_in'],
            'parameters' => $parameters,
            'return_type' => $signature['return_type'],
            'returns_reference' => $signature['returns_reference'],
        ];
    }

    private function validClass(string $class): bool
    {
        return Introspector::isPackageClass($class)
            && preg_match('/^Entelechy\\\\Architect\\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*(?:\\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*$/D', $class) === 1;
    }
}
