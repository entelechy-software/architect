<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Forms\Fields\Field;
use Entelechy\Architect\Mcp\Support\DefinitionFinder;
use Entelechy\Architect\Mcp\Support\Introspector;
use Entelechy\Architect\Table\Column;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use ReflectionClass;
use ReflectionProperty;
use Throwable;

class ArchitectInspectDefinitionTool extends Tool
{
    protected string $name = 'architect_inspect_definition';

    protected string $description = 'Inspect a host definition contract and source. Optionally execute its definition() factory to inspect public configuration; this executes host application code.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'fqcn' => $schema->string()->required()->description('Fully qualified class implementing an Architect definition provider contract.'),
            'evaluate' => $schema->boolean()->description('Explicitly execute definition() and return its public configuration; defaults to false.'),
        ];
    }

    public function handle(Request $request, DefinitionFinder $finder, Introspector $introspector): Response
    {
        $fqcn = $request->get('fqcn');
        $evaluate = $request->get('evaluate', false);
        if (! is_string($fqcn) || ! is_bool($evaluate)) {
            return Response::error('fqcn must be a class name and evaluate must be a boolean.');
        }
        [$class, $error] = $finder->resolve($fqcn);
        if ($class === null) {
            return Response::error((string) $error);
        }

        $reflection = new ReflectionClass($class);
        $result = [
            'class' => $class,
            'type' => $finder->typeOf($class),
            'file' => $reflection->getFileName(),
            'factory' => $introspector->signature($reflection->getMethod('definition')),
            'evaluated' => $evaluate,
        ];
        if ($evaluate) {
            try {
                $definition = $class::definition();
                $result['definition'] = $this->summarise($definition, 0);
            } catch (Throwable $e) {
                return Response::error('Definition factory failed ('.$e::class.'): '.$e->getMessage());
            }
        }

        return Response::json($result);
    }

    private function summarise(mixed $value, int $depth): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }
        if ($value instanceof \Closure) {
            return '[closure]';
        }
        if ($value instanceof \UnitEnum) {
            return $value::class.'::'.$value->name;
        }
        if ($depth >= 4) {
            return is_object($value) ? $value::class : '[nested data]';
        }
        if (is_array($value)) {
            $items = [];
            foreach (array_slice($value, 0, 100, true) as $key => $item) {
                $items[$key] = is_string($key) && $this->sensitive($key)
                    ? '[redacted]'
                    : $this->summarise($item, $depth + 1);
            }

            return $items;
        }
        if (! is_object($value)) {
            return get_debug_type($value);
        }
        if (! Introspector::isPackageClass($value::class)) {
            return '['.$value::class.']';
        }
        if ($value instanceof Column) {
            return [
                'class' => $value::class,
                'key' => $value->getKey(),
                'label' => $value->getLabel(),
                'type' => $value->getType(),
                'rules' => $value->getRules(),
                'sortable' => $value->isSortable(),
                'searchable' => $value->isSearchable(),
            ];
        }
        if ($value instanceof Field) {
            return [
                'class' => $value::class,
                'name' => $value->getName(),
                'label' => $value->getLabel(),
                'required' => $value->isRequired(),
            ];
        }
        $result = ['class' => $value::class];
        foreach ((new ReflectionClass($value))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if (! $property->isStatic() && $property->isInitialized($value) && ! in_array($property->getName(), ['record', 'fillData'], true)) {
                $result[$property->getName()] = $this->sensitive($property->getName())
                    ? '[redacted]'
                    : $this->summarise($property->getValue($value), $depth + 1);
            }
        }

        return $result;
    }

    private function sensitive(string $key): bool
    {
        return (bool) preg_match('/password|secret|token|credential|authorization|cookie|api[_-]?key/i', $key);
    }
}
