<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Mcp\Support\DocsLibrary;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ArchitectDocsTool extends Tool
{
    protected string $name = 'architect_docs';

    protected string $description = 'Search or read the packaged HTML documentation. Documentation may lag the installed API: verify signatures with architect_describe_class.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Search text. Omit to list pages; cannot be combined with page.'),
            'page' => $schema->string()->description('Page slug from the index.'),
            'section' => $schema->string()->description('Optional section ID from the page index; requires page.'),
            'limit' => $schema->integer()->description('Maximum search results, 1–20 (default 8).'),
        ];
    }

    public function handle(Request $request, DocsLibrary $docs): Response
    {
        if (! $docs->available()) {
            return Response::error('Packaged documentation is unavailable, or the PHP DOM extension is missing (expected directory: '.$docs->directory().').');
        }
        $query = $request->get('query');
        $page = $request->get('page');
        $section = $request->get('section');
        $limit = $request->get('limit', 8);
        if (($query !== null && (! is_string($query) || trim($query) === '')) ||
            ($page !== null && (! is_string($page) || $page === '')) ||
            ($section !== null && (! is_string($section) || $section === '' || $page === null)) ||
            ($query !== null && $page !== null) || ! is_int($limit) || $limit < 1 || $limit > 20) {
            return Response::error('Use query or page, not both; section requires page; limit must be 1–20.');
        }
        if ($query !== null) {
            return Response::json(['query' => $query, 'results' => $docs->search($query, $limit)]);
        }
        if ($page !== null) {
            $text = $docs->markdown($page, $section);

            return $text === null ? Response::error('Documentation page or section not found.') : Response::text($text);
        }

        return Response::json(['pages' => $docs->index(), 'notice' => 'Packaged static documentation may lag the installed source.']);
    }
}
