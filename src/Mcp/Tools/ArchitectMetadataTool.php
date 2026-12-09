<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Mcp\Support\MetadataCatalogue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[IsReadOnly]
final class ArchitectMetadataTool extends Tool
{
    protected string $name = 'architect_metadata';

    protected string $description = 'Generate versioned offline metadata for registered controls, components, source defaults, tokens and documented style hooks.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'filter' => $schema->string()->description('Optional case-insensitive search across controls, components and style metadata.'),
        ];
    }

    public function handle(Request $request, MetadataCatalogue $metadata, ControlRegistry $registry): Response
    {
        $filter = $request->get('filter', '');
        if (! is_string($filter)) {
            return Response::error('filter must be a string.');
        }

        try {
            return Response::json($metadata->export($registry, $filter));
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
