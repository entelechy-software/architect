<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ArchitectComponentsTool extends Tool
{
    protected string $name = 'architect_list_components';

    protected string $description = 'List registered Livewire aliases with mount signatures and package Blade components.';

    public function schema(JsonSchema $schema): array
    {
        return ['filter' => $schema->string()->description('Optional component name filter.')];
    }

    public function handle(Request $request, ComponentCatalogue $catalogue): Response
    {
        $filter = $request->get('filter', '');
        if (! is_string($filter)) {
            return Response::error('filter must be a string.');
        }
        $matches = static fn (array $item): bool => $filter === '' || stripos($item['tag'], $filter) !== false;

        return Response::json([
            'livewire' => array_values(array_filter($catalogue->livewire(), $matches)),
            'blade' => array_values(array_filter($catalogue->blade(), $matches)),
        ]);
    }
}
