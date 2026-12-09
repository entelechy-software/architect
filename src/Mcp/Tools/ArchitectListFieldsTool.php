<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Mcp\Support\ControlCatalogue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ArchitectListFieldsTool extends Tool
{
    protected string $name = 'architect_list_fields';

    protected string $description = 'List registered form controls with their classes, categories, value types and maturity. Use architect_describe_class for method signatures.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'filter' => $schema->string()->description('Optional substring in the key, class, category or description.'),
            'maturity' => $schema->string()->description('Optional maturity: stable, beta, experimental or planned.'),
        ];
    }

    public function handle(Request $request, ControlRegistry $registry): Response
    {
        $filter = $request->get('filter', '');
        $maturity = $request->get('maturity', '');
        if (! is_string($filter) || ! is_string($maturity) || ($maturity !== '' && ! in_array($maturity, ['stable', 'beta', 'experimental', 'planned'], true))) {
            return Response::error('Invalid filter or maturity; maturity must be stable, beta, experimental or planned.');
        }

        $fields = (new ControlCatalogue)->fields($registry, $filter, $maturity);

        return Response::json(['fields' => $fields, 'total' => count($fields)]);
    }
}
