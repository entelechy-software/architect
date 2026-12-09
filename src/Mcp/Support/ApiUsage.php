<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use InvalidArgumentException;
use ParseError;
use PhpToken;
use RuntimeException;

/**
 * @phpstan-import-type ApiSnapshot from ApiSnapshots
 */
final class ApiUsage
{
    private const MAX_FILE_BYTES = 1_048_576;

    /**
     * @param  ApiSnapshot  $snapshot
     * @param  array<mixed>  $files
     * @return array<string, mixed>
     */
    public function scan(array $snapshot, array $files, string $root): array
    {
        $root = realpath($root);
        if ($root === false || ! is_dir($root)) {
            throw new InvalidArgumentException('Application root is unavailable.');
        }
        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if (! array_is_list($files) || count($files) < 1 || count($files) > 50) {
            throw new InvalidArgumentException('Select between 1 and 50 PHP files.');
        }

        $classes = [];
        foreach ($snapshot['classes'] as $entry) {
            $classes[strtolower($entry['class'])] = $entry;
        }
        $seen = [];
        $scanned = [];
        $references = [];
        foreach ($files as $file) {
            if (! is_string($file) || $file === '' || str_contains($file, "\0")) {
                throw new InvalidArgumentException('Each file must be a non-empty PHP file path.');
            }
            $absolute = preg_match('~^(?:[A-Za-z]:[\\\\/]|[\\\\/])~', $file) === 1;
            $path = realpath($absolute ? $file : $rootPrefix.$file);
            if ($path === false || ! str_starts_with($path, $rootPrefix) || ! is_file($path)
                || ! str_ends_with($path, '.php') || str_ends_with($path, '.blade.php')) {
                throw new InvalidArgumentException("File '{$file}' must be an existing non-Blade PHP file inside the application root.");
            }
            if (isset($seen[$path])) {
                throw new InvalidArgumentException("File '{$file}' was selected more than once.");
            }
            $seen[$path] = true;
            $source = is_readable($path) ? file_get_contents($path, false, null, 0, self::MAX_FILE_BYTES + 1) : false;
            if ($source === false) {
                throw new RuntimeException("Cannot read PHP file '{$file}'.");
            }
            if (strlen($source) > self::MAX_FILE_BYTES) {
                throw new InvalidArgumentException("PHP file '{$file}' exceeds 1 MiB.");
            }
            $relative = substr($path, strlen($rootPrefix));
            try {
                $tokens = array_values(PhpToken::tokenize($source, TOKEN_PARSE));
            } catch (ParseError $exception) {
                throw new InvalidArgumentException("Cannot parse PHP file '{$file}' at line {$exception->getLine()}.", previous: $exception);
            }
            $scanned[] = ['path' => $relative, 'sha256' => hash('sha256', $source)];
            foreach ($this->segments($tokens) as $segment) {
                foreach ($this->references($segment['tokens'], $segment['namespace'], $segment['imports'], $classes, $relative) as $reference) {
                    $references[] = $reference;
                    if (count($references) > 10_000) {
                        throw new InvalidArgumentException('Usage report exceeds 10,000 references; select fewer files.');
                    }
                }
            }
        }

        return [
            'schema_version' => 1,
            'snapshot' => [
                'schema_version' => $snapshot['schema_version'],
                'package_version' => $snapshot['package_version'],
                'package_reference' => $snapshot['package_reference'],
                'php_version' => $snapshot['php_version'],
            ],
            'files' => $scanned,
            'references' => $references,
            'scope' => 'Selected PHP files only: literal new expressions, ::class references and static method calls resolved against the snapshot using namespace and class imports. Instance calls, dynamic names, inheritance, reflection, Blade, strings, comments and unselected files are not analyzed. A method absent from the snapshot is not necessarily invalid. Review all results manually; no application files are modified.',
        ];
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @return list<array{namespace: string, imports: array<string, string>, tokens: list<PhpToken>}>
     */
    private function segments(array $tokens): array
    {
        $tokens = array_values(array_filter($tokens, static fn (PhpToken $token): bool => ! $token->isIgnorable()));
        $segments = [];
        $namespace = '';
        $imports = [];
        $segmentTokens = [];
        $depth = 0;
        $namespaceDepth = 0;
        $bracketed = false;
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if ($token->id === T_NAMESPACE && $depth === 0) {
                $name = '';
                while (isset($tokens[++$i]) && ! $tokens[$i]->is([';', '{'])) {
                    $name .= $tokens[$i]->text;
                }
                if (! isset($tokens[$i])) {
                    throw new InvalidArgumentException('Incomplete namespace declaration.');
                }
                $bracketed = $tokens[$i]->is('{');
                $depth = $bracketed ? 1 : 0;
                $namespaceDepth = $depth;
                $segments[] = $this->segment($namespace, $imports, $segmentTokens);
                $namespace = $name;
                $imports = [];
                $segmentTokens = [];

                continue;
            }
            if ($token->id === T_USE && $depth === $namespaceDepth && isset($tokens[$i + 1]) && ! $tokens[$i + 1]->is('(')) {
                $statement = [];
                while (isset($tokens[++$i]) && ! $tokens[$i]->is(';')) {
                    $statement[] = $tokens[$i];
                }
                if (! isset($tokens[$i])) {
                    throw new InvalidArgumentException('Incomplete import declaration.');
                }
                $segments[] = $this->segment($namespace, $imports, $segmentTokens);
                $imports = $this->imports($statement, $imports);
                $segmentTokens = [];

                continue;
            }
            $segmentTokens[] = $token;
            if ($token->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
            } elseif ($token->is('}')) {
                $depth--;
                if ($bracketed && $depth === 0) {
                    $bracketed = false;
                    $namespaceDepth = 0;
                    $segments[] = $this->segment($namespace, $imports, $segmentTokens);
                    $namespace = '';
                    $imports = [];
                    $segmentTokens = [];
                }
            }
        }

        $segments[] = $this->segment($namespace, $imports, $segmentTokens);

        return $segments;
    }

    /**
     * @param  array<string, string>  $imports
     * @param  list<PhpToken>  $tokens
     * @return array{namespace: string, imports: array<string, string>, tokens: list<PhpToken>}
     */
    private function segment(string $namespace, array $imports, array $tokens): array
    {
        return ['namespace' => $namespace, 'imports' => $imports, 'tokens' => $tokens];
    }

    /**
     * @param  list<PhpToken>  $statement
     * @param  array<string, string>  $imports
     * @return array<string, string>
     */
    private function imports(array $statement, array $imports): array
    {
        if (isset($statement[0]) && $statement[0]->is([T_FUNCTION, T_CONST])) {
            return $imports;
        }
        $open = null;
        foreach ($statement as $index => $token) {
            if ($token->is('{')) {
                $open = $index;
                break;
            }
        }
        $prefix = '';
        if ($open !== null) {
            foreach (array_slice($statement, 0, $open) as $token) {
                $prefix .= $token->text;
            }
            if ($statement === [] || ! $statement[array_key_last($statement)]->is('}')) {
                throw new InvalidArgumentException('Unsupported grouped import.');
            }
            $statement = array_slice($statement, $open + 1, -1);
        }
        $parts = [[]];
        foreach ($statement as $token) {
            if ($token->is(',')) {
                $parts[] = [];
            } else {
                $parts[array_key_last($parts)][] = $token;
            }
        }
        foreach ($parts as $part) {
            if ($part === [] || $part[0]->is([T_FUNCTION, T_CONST])) {
                continue;
            }
            $name = $prefix;
            $alias = null;
            for ($i = 0; $i < count($part); $i++) {
                if ($part[$i]->id === T_AS) {
                    $alias = $part[$i + 1]->text ?? null;
                    break;
                }
                $name .= $part[$i]->text;
            }
            $name = ltrim($name, '\\');
            $pieces = explode('\\', $name);
            $alias ??= end($pieces);
            if ($name === '' || $alias === '' || isset($imports[strtolower($alias)])) {
                throw new InvalidArgumentException('Invalid or duplicate class import.');
            }
            $imports[strtolower($alias)] = $name;
        }

        return $imports;
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @param  array<string, string>  $imports
     * @param  array<string, array{class: string, available: bool, methods: list<array{name: string, static: bool, deprecated: bool}>}>  $classes
     * @return list<array<string, mixed>>
     */
    private function references(array $tokens, string $namespace, array $imports, array $classes, string $file): array
    {
        $references = [];
        foreach ($tokens as $index => $token) {
            if (! $token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE])) {
                continue;
            }
            $isNew = isset($tokens[$index - 1]) && $tokens[$index - 1]->id === T_NEW;
            $isStatic = isset($tokens[$index + 1]) && $tokens[$index + 1]->id === T_DOUBLE_COLON;
            if (! $isNew && ! $isStatic) {
                continue;
            }
            $class = $this->resolve($token, $namespace, $imports);
            if (! isset($classes[strtolower($class)])) {
                continue;
            }
            $entry = $classes[strtolower($class)];
            $reference = [
                'file' => $file,
                'line' => $token->line,
                'class' => $entry['class'],
                'class_available' => $entry['available'],
                'kind' => 'construction',
            ];
            if (! $isNew) {
                $member = $tokens[$index + 2] ?? null;
                if ($member === null) {
                    continue;
                }
                if ($member->is([T_CLASS, T_STRING]) && strcasecmp($member->text, 'class') === 0) {
                    $reference['kind'] = 'class_reference';
                } elseif ($member->id === T_STRING && isset($tokens[$index + 3]) && $tokens[$index + 3]->is('(')) {
                    $reference['kind'] = 'static_call';
                    $reference['method'] = $member->text;
                    $reference['snapshot_status'] = $entry['available'] ? 'not_recorded' : 'class_unavailable';
                    foreach ($entry['methods'] as $method) {
                        if (strcasecmp($method['name'], $member->text) === 0) {
                            $reference['snapshot_status'] = $method['deprecated'] ? 'deprecated' : 'recorded';
                            $reference['snapshot_static'] = $method['static'];
                            break;
                        }
                    }
                } else {
                    continue;
                }
            }
            $references[] = $reference;
        }

        return $references;
    }

    /** @param array<string, string> $imports */
    private function resolve(PhpToken $token, string $namespace, array $imports): string
    {
        if ($token->id === T_NAME_FULLY_QUALIFIED) {
            return ltrim($token->text, '\\');
        }
        if ($token->id === T_NAME_RELATIVE) {
            return ltrim($namespace.'\\'.substr($token->text, strlen('namespace\\')), '\\');
        }
        $parts = explode('\\', $token->text);
        $first = strtolower($parts[0]);
        if (isset($imports[$first])) {
            $parts[0] = $imports[$first];

            return implode('\\', $parts);
        }

        return ltrim($namespace.'\\'.$token->text, '\\');
    }
}
