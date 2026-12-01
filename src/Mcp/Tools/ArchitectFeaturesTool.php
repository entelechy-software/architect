<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Mcp\Support\FeatureCatalogue;
use Entelechy\Architect\Mcp\Support\Introspector;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ArchitectFeaturesTool extends Tool
{
    protected string $name = 'architect_features';

    protected string $description = 'List Architect feature areas or inspect an area, its entry points, builders, contracts, configuration keys and classes.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'area' => $schema->string()->description('Optional feature area: '.implode(', ', FeatureCatalogue::keys()).'.'),
            'include_classes' => $schema->boolean()->description('Include source class index for the selected area; defaults to false.'),
        ];
    }

    public function handle(Request $request, Introspector $introspector): Response
    {
        $area = $request->get('area');
        $include = $request->get('include_classes', false);
        $areas = FeatureCatalogue::areas();
        if (! is_bool($include) || ($area !== null && (! is_string($area) || ! isset($areas[$area])))) {
            return Response::error('Invalid area or include_classes. Available areas: '.implode(', ', FeatureCatalogue::keys()).'.');
        }
        if ($area === null) {
            $index = [];
            foreach ($areas as $key => $feature) {
                $index[] = ['area' => $key, 'title' => $feature['title'], 'summary' => $feature['summary']];
            }

            return Response::json(['areas' => $index, 'entry_points' => $introspector->entryPoints()]);
        }

        $feature = $areas[$area];
        if ($include) {
            $classes = [];
            foreach ($feature['namespaces'] as $namespace) {
                foreach ($introspector->classesIn($namespace) as $class) {
                    $classes[$class] = $introspector->brief($class);
                }
            }
            $feature['classes'] = array_values($classes);
        }

        return Response::json(['area' => $area] + $feature);
    }
}
