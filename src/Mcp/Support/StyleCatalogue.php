<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use RuntimeException;

final class StyleCatalogue
{
    public function __construct(private ?string $stylesheet = null) {}

    /** @return array<string, string|int|list<array<string, string>>> */
    public function discover(string $kind, string $filter = ''): array
    {
        $path = $this->stylesheet ?? dirname(__DIR__, 3).'/resources/css/architect.css';
        if (! is_file($path) || ! is_readable($path) || ($css = file_get_contents($path)) === false) {
            throw new RuntimeException('Architect source stylesheet is unavailable.');
        }

        $items = match ($kind) {
            'tokens' => $this->tokens($css),
            'hooks' => $this->hooks(),
            default => throw new RuntimeException('Unknown style discovery kind.'),
        };
        $items = array_values(array_filter($items, static fn (array $item): bool => $filter === '' || stripos(implode(' ', $item), $filter) !== false));

        return [
            'schema_version' => 2,
            'source' => 'resources/css/architect.css',
            'source_sha256' => hash('sha256', $css),
            'scope' => $kind === 'tokens'
                ? 'All --arch-* declarations in the package source stylesheet, including scoped overrides; each entry records its nearest CSS block, not computed or host theme values.'
                : 'Selected documented hooks, not an exhaustive selector inventory or stability guarantee.',
            $kind => $items,
            'total' => count($items),
        ];
    }

    /** @return list<array{name: string, default: string, scope: string}> */
    private function tokens(string $css): array
    {
        if (preg_match_all('/^:root\s*\{\s*(.*?)^\}/ms', $css, $blocks) !== 1) {
            throw new RuntimeException('Architect source stylesheet must contain exactly one supported root token block.');
        }
        $block = preg_replace_callback(
            <<<'REGEX'
~("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')|/\*.*?\*/~s
REGEX,
            static fn (array $match): string => $match[1] ?? ' ',
            $blocks[1][0],
        );
        if ($block === null) {
            throw new RuntimeException('Unable to read Architect root token comments.');
        }
        $tokens = [];
        $offset = 0;
        $length = strlen($block);
        while ($offset < $length) {
            if (trim(substr($block, $offset)) === '') {
                break;
            }
            if (preg_match(
                <<<'REGEX'
~\G\s*(--arch-[a-z0-9-]+)\s*:\s*((?:[^;{}"'/]|/(?!\*)|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')+);~A
REGEX,
                $block,
                $match,
                0,
                $offset,
            ) !== 1
                || trim($match[2]) === '' || isset($tokens[$match[1]])) {
                throw new RuntimeException('Unsupported or duplicate declaration in Architect root token block.');
            }
            $tokens[$match[1]] = ['name' => $match[1], 'default' => trim($match[2])];
            $offset += strlen($match[0]);
        }
        if ($tokens === []) {
            throw new RuntimeException('Architect root token block is empty.');
        }

        $cleanCss = preg_replace_callback(
            <<<'REGEX'
~("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')|/\*.*?\*/~s
REGEX,
            static fn (array $match): string => $match[1] ?? ' ',
            $css,
        );
        if ($cleanCss === null || preg_match_all(
            <<<'REGEX'
~(--arch-[a-z0-9-]+)\s*:\s*((?:[^;{}"'/]|/(?!\*)|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')+);~s
REGEX,
            $cleanCss,
            $declarations,
            PREG_OFFSET_CAPTURE,
        ) === false || count($declarations[0]) < count($tokens)) {
            throw new RuntimeException('Unable to discover Architect source token declarations.');
        }
        $all = [];
        foreach ($declarations[1] as $index => [$name, $offset]) {
            $scope = $this->scopeAt($cleanCss, $offset);
            $value = trim($declarations[2][$index][0]);
            if ($value === '') {
                throw new RuntimeException('Architect source token declaration has an empty value.');
            }
            $all[] = ['name' => $name, 'default' => $value, 'scope' => $scope];
        }

        return $all;
    }

    private function scopeAt(string $css, int $offset): string
    {
        $before = substr($css, 0, $offset);
        $open = strrpos($before, '{');
        $close = strrpos($before, '}');
        if ($open === false || ($close !== false && $close > $open)) {
            throw new RuntimeException('Architect source token declaration is outside a CSS block.');
        }
        $prefix = substr($css, 0, $open);
        $previousOpen = strrpos($prefix, '{');
        $previousClose = strrpos($prefix, '}');
        $boundary = max($previousOpen === false ? -1 : $previousOpen, $previousClose === false ? -1 : $previousClose);
        $scope = preg_replace('/\s+/', ' ', trim(substr($css, $boundary + 1, $open - $boundary - 1)));
        if ($scope === null || $scope === '') {
            throw new RuntimeException('Unable to identify Architect source token scope.');
        }

        return $scope;
    }

    /** @return list<array{selector: string, description: string, docs: string}> */
    private function hooks(): array
    {
        return [
            ['selector' => '[data-arch-density="compact"]', 'description' => 'Reduce the shared gap scale in a scoped region.', 'docs' => 'architect-styling#customisation'],
            ['selector' => '[data-arch-density="standard"]', 'description' => 'Restore the standard shared gap scale in a nested region.', 'docs' => 'architect-styling#customisation'],
            ['selector' => '[data-theme="dark"]', 'description' => 'Apply inherited dark appearance tokens.', 'docs' => 'architect-styling#dark-mode'],
            ['selector' => '[data-theme="light"]', 'description' => 'Restore light appearance inside a dark region.', 'docs' => 'architect-styling#dark-mode'],
            ['selector' => '.arch-directional-icon', 'description' => 'Mirror directional icons in right-to-left context.', 'docs' => 'architect-rendering#standalone-modal'],
        ];
    }
}
