<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use RuntimeException;

/**
 * Reads the shipped HTML documentation snapshot as searchable markdown,
 * split into the sections the pages are already organised in.
 */
final class DocsLibrary
{
    /** @var array<string, array{slug: string, title: string, sections: list<array{id: string, heading: string, text: string}>}|null> */
    private array $cache = [];

    public function __construct(private readonly ?string $directory = null) {}

    public function directory(): string
    {
        return $this->directory ?? Introspector::packageRoot().'/resources/mcp/docs';
    }

    public function available(): bool
    {
        return extension_loaded('dom') && is_dir($this->directory());
    }

    /** @return list<string> */
    public function slugs(): array
    {
        $slugs = [];

        foreach (glob($this->directory().'/*.html') ?: [] as $file) {
            $slugs[] = basename($file, '.html');
        }

        $order = array_keys(FeatureCatalogue::docsPages());

        usort($slugs, static function (string $a, string $b) use ($order): int {
            $ia = array_search($a, $order, true);
            $ib = array_search($b, $order, true);

            return [$ia === false ? PHP_INT_MAX : $ia, $a] <=> [$ib === false ? PHP_INT_MAX : $ib, $b];
        });

        return $slugs;
    }

    /** @return list<array{slug: string, title: string, sections: list<array{id: string, heading: string}>}> */
    public function index(): array
    {
        if (! $this->available()) {
            return [];
        }
        $pages = [];

        foreach ($this->slugs() as $slug) {
            $page = $this->page($slug);

            if ($page === null) {
                continue;
            }

            $pages[] = [
                'slug' => $slug,
                'title' => $page['title'],
                'sections' => array_map(static fn (array $s): array => ['id' => $s['id'], 'heading' => $s['heading']], $page['sections']),
            ];
        }

        return $pages;
    }

    /**
     * @return array{schema_version: int, scope: string, pages: list<array{slug: string, sha256: string, html: string}>}
     */
    public function export(): array
    {
        if (! $this->available()) {
            throw new RuntimeException('Packaged documentation or the PHP DOM extension is unavailable.');
        }
        $slugs = $this->slugs();
        if ($slugs === []) {
            throw new RuntimeException('The packaged documentation directory contains no HTML pages.');
        }
        $pages = [];
        foreach ($slugs as $slug) {
            if (! preg_match('/^[a-z0-9][a-z0-9-]*$/D', $slug)) {
                throw new RuntimeException("Invalid packaged documentation slug '{$slug}'.");
            }
            $path = $this->directory().'/'.$slug.'.html';
            $html = is_readable($path) ? file_get_contents($path) : false;
            if ($html === false) {
                throw new RuntimeException("Cannot read packaged documentation page '{$slug}'.");
            }
            $pages[] = ['slug' => $slug, 'sha256' => hash('sha256', $html), 'html' => $html];
        }

        return [
            'schema_version' => 1,
            'scope' => 'Exact packaged HTML pages; may lag installed source and exclude host documentation or published overrides.',
            'pages' => $pages,
        ];
    }

    /** @return array{slug: string, title: string, sections: list<array{id: string, heading: string, text: string}>}|null */
    public function page(string $slug): ?array
    {
        if (! preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) {
            return null;
        }

        if (array_key_exists($slug, $this->cache)) {
            return $this->cache[$slug];
        }

        $file = $this->directory().'/'.$slug.'.html';

        return $this->cache[$slug] = is_file($file) ? $this->parse($slug, (string) file_get_contents($file)) : null;
    }

    /** Whole page (or one section) as markdown. */
    public function markdown(string $slug, ?string $section = null): ?string
    {
        $page = $this->page($slug);

        if ($page === null) {
            return null;
        }

        $out = [];

        foreach ($page['sections'] as $s) {
            if ($section !== null && $s['id'] !== $section) {
                continue;
            }

            $out[] = ($s['heading'] !== '' ? '## '.$s['heading']."\n\n" : '').$s['text'];
        }

        if ($section !== null && $out === []) {
            return null;
        }

        return ($section === null ? '# '.$page['title']."\n\n" : '').implode("\n\n", $out);
    }

    /**
     * @return list<array{page: string, page_title: string, section: string, heading: string, score: int, snippet: string}>
     */
    public function search(string $query, int $limit = 8): array
    {
        $terms = array_values(array_filter(
            preg_split('/[^\p{L}\p{N}_:\\\\$>-]+/u', mb_strtolower($query)) ?: [],
            static fn (string $t): bool => mb_strlen($t) > 1,
        ));

        if ($terms === []) {
            return [];
        }

        $hits = [];

        foreach ($this->slugs() as $slug) {
            $page = $this->page($slug);

            if ($page === null) {
                continue;
            }

            foreach ($page['sections'] as $section) {
                $text = mb_strtolower($section['text']);
                $heading = mb_strtolower($section['heading'].' '.$page['title']);
                $score = 0;
                $first = null;

                foreach ($terms as $term) {
                    $inText = substr_count($text, $term);
                    $score += min($inText, 10) + (str_contains($heading, $term) ? 6 : 0);

                    if ($inText > 0) {
                        $pos = mb_strpos($text, $term);
                        if ($pos !== false) {
                            $first = $first === null ? $pos : min($first, $pos);
                        }
                    }
                }

                if ($score === 0) {
                    continue;
                }

                $hits[] = [
                    'page' => $slug,
                    'page_title' => $page['title'],
                    'section' => $section['id'],
                    'heading' => $section['heading'],
                    'score' => $score,
                    'snippet' => $this->snippet($section['text'], $first ?? 0),
                ];
            }
        }

        usort($hits, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($hits, 0, max(1, $limit));
    }

    private function snippet(string $text, int $position): string
    {
        $start = max(0, $position - 80);
        $snippet = trim(preg_replace('/\s+/', ' ', mb_substr($text, $start, 320)) ?? '');

        return ($start > 0 ? '…' : '').$snippet.(mb_strlen($text) > $start + 320 ? '…' : '');
    }

    /** @return array{slug: string, title: string, sections: list<array{id: string, heading: string, text: string}>}|null */
    private function parse(string $slug, string $html): ?array
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            throw new RuntimeException("Could not parse documentation page '{$slug}'.");
        }

        $xpath = new DOMXPath($dom);
        $mainNodes = $xpath->query('//main');
        if ($mainNodes === false) {
            throw new RuntimeException('Cannot query the documentation main element.');
        }
        $main = $mainNodes->item(0);

        if (! $main instanceof DOMElement) {
            return null;
        }

        $titleNodes = $xpath->query('.//h1', $main);
        if ($titleNodes === false) {
            throw new RuntimeException('Cannot query the documentation title.');
        }
        $titleNode = $titleNodes->item(0);
        $title = $titleNode instanceof DOMNode ? trim($titleNode->textContent) : $slug;

        $sections = [];
        $loose = [];

        foreach ($main->childNodes as $child) {
            if ($child instanceof DOMElement && $child->tagName === 'section') {
                $headingNodes = $xpath->query('.//h2', $child);
                if ($headingNodes === false) {
                    throw new RuntimeException('Cannot query the documentation section heading.');
                }
                $heading = $headingNodes->item(0);
                $headingText = $heading instanceof DOMNode ? trim($heading->textContent) : '';

                $sections[] = [
                    'id' => $child->getAttribute('id') ?: $this->slugify($headingText),
                    'heading' => $headingText,
                    'text' => trim($this->render($child, skipFirstHeading: true)),
                ];

                continue;
            }

            if ($child instanceof DOMElement && $child->tagName === 'h1') {
                continue;
            }

            $loose[] = $this->render($child);
        }

        $intro = trim(implode('', $loose));

        if ($intro !== '') {
            array_unshift($sections, ['id' => 'overview', 'heading' => '', 'text' => $intro]);
        }

        return ['slug' => $slug, 'title' => $title, 'sections' => $sections];
    }

    private function render(DOMNode $node, bool $skipFirstHeading = false): string
    {
        $out = '';
        $skipped = ! $skipFirstHeading;

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && ! $skipped && in_array($child->tagName, ['h2'], true)) {
                $skipped = true;

                continue;
            }

            $out .= $this->block($child);
        }

        return $out;
    }

    private function block(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            $text = preg_replace('/\s+/', ' ', $node->textContent) ?? '';

            return trim($text) === '' ? '' : $text;
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $tag = $node->tagName;

        switch ($tag) {
            case 'script':
            case 'style':
            case 'nav':
                return '';
            case 'pre':
                return "\n```\n".rtrim($node->textContent)."\n```\n\n";
            case 'h2':
            case 'h3':
            case 'h4':
                return "\n".str_repeat('#', (int) substr($tag, 1) + 1).' '.trim($node->textContent)."\n\n";
            case 'p':
                return trim($this->inline($node))."\n\n";
            case 'ul':
            case 'ol':
                $items = '';
                $i = 1;

                foreach ($node->childNodes as $li) {
                    if ($li instanceof DOMElement && $li->tagName === 'li') {
                        $items .= ($tag === 'ol' ? $i++.'. ' : '- ').trim($this->inline($li))."\n";
                    }
                }

                return $items."\n";
            case 'table':
                return $this->table($node);
            case 'br':
                return "\n";
            case 'div':
            case 'section':
            case 'details':
            case 'blockquote':
            case 'article':
                return $this->render($node);
            default:
                return $this->inline($node);
        }
    }

    private function inline(DOMNode $node): string
    {
        $out = '';

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $out .= preg_replace('/\s+/', ' ', $child->textContent);

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $out .= match ($child->tagName) {
                'code' => '`'.trim($child->textContent).'`',
                'strong', 'b' => '**'.trim($this->inline($child)).'**',
                'em', 'i' => '*'.trim($this->inline($child)).'*',
                'br' => "\n",
                'script', 'style' => '',
                'pre' => "\n```\n".rtrim($child->textContent)."\n```\n",
                'ul', 'ol', 'table', 'div', 'p' => "\n".$this->block($child),
                default => $this->inline($child),
            };
        }

        return $out;
    }

    private function table(DOMElement $table): string
    {
        $rows = [];

        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];

            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array($cell->tagName, ['td', 'th'], true)) {
                    $cells[] = trim(str_replace('|', '\\|', preg_replace('/\s+/', ' ', $this->inline($cell)) ?? ''));
                }
            }

            if ($cells !== []) {
                $rows[] = '| '.implode(' | ', $cells).' |';
            }
        }

        if ($rows === []) {
            return '';
        }

        $columns = substr_count($rows[0], ' | ') + 1;
        array_splice($rows, 1, 0, ['|'.str_repeat(' --- |', $columns)]);

        return implode("\n", $rows)."\n\n";
    }

    private function slugify(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-') ?: 'section';
    }
}
