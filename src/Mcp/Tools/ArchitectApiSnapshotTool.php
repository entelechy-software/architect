<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Mcp\Support\ApiSnapshots;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[IsReadOnly]
class ArchitectApiSnapshotTool extends Tool
{
    protected string $name = 'architect_api_snapshot';

    protected string $description = 'Capture public package-declared methods, signatures and optional schema 3 constructors for selected Architect classes. Autoloads classes.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'classes' => $schema->array()->items($schema->string())->required()->description('One to 100 fully qualified Architect class names.'),
            'schema_version' => $schema->integer()->enum([1, 2, 3])->description('Snapshot schema: 2 by default; choose the baseline schema when comparing.'),
        ];
    }

    public function handle(Request $request, ApiSnapshots $snapshots): Response
    {
        $classes = $request->get('classes');
        $schema = $request->get('schema_version', 2);
        if (! is_array($classes) || ! array_is_list($classes) || ! is_int($schema) || ! in_array($schema, [1, 2, 3], true)) {
            return Response::error('classes must be an array of Architect class names and schema_version must be 1, 2 or 3.');
        }
        try {
            return Response::json($snapshots->capture($classes, $schema));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
