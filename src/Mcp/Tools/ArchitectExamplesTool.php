<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Mcp\Support\ExampleCatalogue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[IsReadOnly]
class ArchitectExamplesTool extends Tool
{
    protected string $name = 'architect_examples';

    protected string $description = 'Find packaged runnable Blade examples or read one example without executing it.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'filter' => $schema->string()->description('Optional case-insensitive search; cannot be combined with id.'),
            'id' => $schema->string()->description('Example ID from the index.'),
        ];
    }

    public function handle(Request $request, ExampleCatalogue $catalogue): Response
    {
        $filter = $request->get('filter');
        $id = $request->get('id');
        if (($filter !== null && (! is_string($filter) || trim($filter) === ''))
            || ($id !== null && (! is_string($id) || trim($id) === ''))
            || ($filter !== null && $id !== null)) {
            return Response::error('Use a non-empty filter or example id, not both.');
        }
        try {
            if ($id !== null) {
                $result = $catalogue->find($id);

                return $result === null ? Response::error('Example not found.') : Response::json(['schema_version' => 1, ...$result]);
            }
            $examples = $catalogue->index($filter ?? '');

            return Response::json(['schema_version' => 1, 'examples' => $examples, 'total' => count($examples)]);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
