<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use RuntimeException;

final class ExampleCatalogue
{
    public function __construct(private readonly ?string $directory = null) {}

    /**
     * @return list<array{id: string, title: string, description: string, source: string, requirements: string, notes: string}>
     */
    public function index(string $filter = ''): array
    {
        $examples = [
            [
                'id' => 'workspace-layout',
                'title' => 'Responsive workspace layout',
                'description' => 'Compose cards, a badge and a responsive grid using layout components.',
                'source' => 'resources/views/examples/workspace-layout.blade.php',
                'requirements' => 'Architect Blade components and published CSS.',
                'notes' => 'Replace the sample content with application data.',
            ],
            [
                'id' => 'single-choice',
                'title' => 'Single choice',
                'description' => 'Render an accessible native radio choice with a default value.',
                'source' => 'resources/views/examples/single-choice.blade.php',
                'requirements' => 'Architect Blade components and published CSS.',
                'notes' => 'Use a unique name per form; add form handling, server validation and persistence in the host.',
            ],
            [
                'id' => 'disclosure-group',
                'title' => 'Exclusive disclosures',
                'description' => 'Show one native disclosure at a time in a named group.',
                'source' => 'resources/views/examples/disclosure-group.blade.php',
                'requirements' => 'Architect Blade components, published CSS and browser support for named details groups.',
                'notes' => 'Use a name unique across the document; translate the sample copy.',
            ],
            [
                'id' => 'feedback-callout',
                'title' => 'Feedback callout',
                'description' => 'Show a labeled, non-live warning callout with host-provided content.',
                'source' => 'resources/views/examples/feedback-callout.blade.php',
                'requirements' => 'Architect Blade components and published CSS.',
                'notes' => 'Callouts do not announce dynamic updates by default; provide a live region when the host workflow needs one.',
            ],
        ];

        return array_values(array_filter($examples, static fn (array $example): bool => $filter === '' || stripos(implode(' ', $example), $filter) !== false));
    }

    /**
     * @return array{example: array{id: string, title: string, description: string, source: string, requirements: string, notes: string}, blade: string, source_sha256: string}|null
     */
    public function find(string $id): ?array
    {
        foreach ($this->index() as $example) {
            if ($example['id'] !== $id) {
                continue;
            }
            $path = ($this->directory ?? Introspector::packageRoot().'/resources/views/examples').'/'.$id.'.blade.php';
            if (! is_file($path) || ! is_readable($path) || ($blade = file_get_contents($path)) === false) {
                throw new RuntimeException("Packaged example '{$id}' is unavailable.");
            }

            return ['example' => $example, 'blade' => $blade, 'source_sha256' => hash('sha256', $blade)];
        }

        return null;
    }
}
