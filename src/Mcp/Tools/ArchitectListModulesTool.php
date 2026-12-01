<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Mcp\Support\DefinitionFinder;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

class ArchitectListModulesTool extends Tool
{
    protected string $name = 'architect_list_modules';

    protected string $description = 'Discover host application definition classes implementing Architect provider contracts. Discovery autoloads host classes.';

    public function schema(JsonSchema $schema): array
    {
        return ['type' => $schema->string()->description('Optional definition type: '.implode(', ', DefinitionFinder::types()).'.')];
    }

    public function handle(Request $request, DefinitionFinder $finder): Response
    {
        $type = $request->get('type');
        if ($type !== null && (! is_string($type) || DefinitionFinder::normaliseType($type) === null)) {
            return Response::error('Invalid type. Choose '.implode(', ', DefinitionFinder::types()).'.');
        }
        try {
            $paths = $finder->paths();
            $definitions = $finder->find($type);
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }

        return Response::json(['definitions' => $definitions, 'total' => count($definitions), 'paths' => $paths]);
    }
}
