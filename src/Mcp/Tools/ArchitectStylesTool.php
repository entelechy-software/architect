<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Mcp\Support\StyleCatalogue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[IsReadOnly]
class ArchitectStylesTool extends Tool
{
    protected string $name = 'architect_styles';

    protected string $description = 'Discover source CSS custom-property declarations or selected documented styling hooks, not computed theme values.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(['tokens', 'hooks'])->required(),
            'filter' => $schema->string()->description('Optional case-insensitive name or description filter.'),
        ];
    }

    public function handle(Request $request, StyleCatalogue $catalogue): Response
    {
        $kind = $request->get('kind');
        $filter = $request->get('filter', '');
        if (! in_array($kind, ['tokens', 'hooks'], true) || ! is_string($filter)) {
            return Response::error('kind must be tokens or hooks and filter must be a string.');
        }
        try {
            return Response::json($catalogue->discover($kind, $filter));
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
