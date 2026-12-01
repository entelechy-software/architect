<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Mcp\Support\Introspector;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ArchitectDescribeClassTool extends Tool
{
    protected string $name = 'architect_describe_class';

    protected string $description = 'Inspect the actual public API and method signatures of an Architect package class, interface, trait or enum.';

    public function schema(JsonSchema $schema): array
    {
        return ['class' => $schema->string()->required()->description('Fully qualified class name under Entelechy\\Architect\\.')];
    }

    public function handle(Request $request, Introspector $introspector): Response
    {
        $class = $request->get('class');
        if (! is_string($class) || ! Introspector::isPackageClass($class)
            || ! in_array(ltrim($class, '\\'), $introspector->classesIn(), true)) {
            return Response::error('Class must be an existing class in the Architect package. Use architect_features with include_classes to find names.');
        }

        return Response::json($introspector->describe(ltrim($class, '\\')));
    }
}
