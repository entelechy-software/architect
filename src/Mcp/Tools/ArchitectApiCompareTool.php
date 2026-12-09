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

#[IsReadOnly]
class ArchitectApiCompareTool extends Tool
{
    protected string $name = 'architect_api_compare';

    protected string $description = 'Compare two supplied API snapshot JSON strings without reading or writing files; this is not a compatibility guarantee.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'before_json' => $schema->string()->required()->description('Baseline snapshot JSON.'),
            'after_json' => $schema->string()->required()->description('Current snapshot JSON for the same selected class names.'),
        ];
    }

    public function handle(Request $request, ApiSnapshots $snapshots): Response
    {
        $before = $request->get('before_json');
        $after = $request->get('after_json');
        if (! is_string($before) || ! is_string($after)) {
            return Response::error('before_json and after_json must be snapshot JSON strings.');
        }
        try {
            return Response::json($snapshots->compare($snapshots->fromJson($before), $snapshots->fromJson($after)));
        } catch (InvalidArgumentException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
