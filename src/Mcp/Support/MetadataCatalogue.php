<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use Composer\InstalledVersions;
use Entelechy\Architect\Forms\ControlRegistry;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

final class MetadataCatalogue
{
    private SourceMethodDefaults $sourceDefaults;

    private BladePropMetadata $bladeProps;

    public function __construct(
        private readonly ComponentCatalogue $components = new ComponentCatalogue,
        private readonly Introspector $introspector = new Introspector,
        private readonly ControlCatalogue $controls = new ControlCatalogue,
        private readonly StyleCatalogue $styles = new StyleCatalogue,
    ) {
        $this->sourceDefaults = new SourceMethodDefaults;
        $this->bladeProps = new BladePropMetadata;
    }

    /** @return array<string, mixed> */
    public function export(ControlRegistry $registry, string $filter = ''): array
    {
        $fields = [];
        foreach ($this->controls->fields($registry, $filter) as $control) {
            if (! class_exists($control['class'])) {
                throw new RuntimeException("Control class '{$control['class']}' is unavailable.");
            }
            $reflection = new ReflectionClass($control['class']);
            $file = $reflection->getFileName();
            if ($file === false || ($source = file_get_contents($file)) === false) {
                throw new RuntimeException("Cannot read control source for '{$control['class']}'.");
            }
            $options = [];
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isStatic() || $method->isConstructor() || str_starts_with($method->getName(), '__')
                    || $method->getNumberOfParameters() === 0 || ! $this->isFluent($method, $reflection)) {
                    continue;
                }
                $options[] = $this->method($method);
            }
            usort($options, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
            $fields[] = [
                ...$control,
                'source_sha256' => hash('sha256', $source),
                'options' => $options,
            ];
        }

        $components = ['livewire' => [], 'blade' => []];
        foreach ($this->components->livewire() as $component) {
            if ($filter !== '' && stripos(implode(' ', $component), $filter) === false) {
                continue;
            }
            $reflection = class_exists($component['class']) ? new ReflectionClass($component['class']) : null;
            $file = $reflection?->getFileName();
            if ($file === false || $file === null || ($source = file_get_contents($file)) === false) {
                throw new RuntimeException("Cannot read component source for '{$component['class']}'.");
            }
            $mount = $reflection->hasMethod('mount') ? $this->method($reflection->getMethod('mount')) : null;
            $components['livewire'][] = [
                ...$component,
                'source_sha256' => hash('sha256', $source),
                'mount_options' => $mount,
            ];
        }
        foreach ($this->components->blade() as $component) {
            if ($filter !== '' && stripos(implode(' ', $component), $filter) === false) {
                continue;
            }
            $path = Introspector::packageRoot().'/'.$component['source'];
            if (! is_readable($path) || ($source = file_get_contents($path)) === false) {
                throw new RuntimeException("Cannot read Blade component source '{$component['source']}'.");
            }
            $item = [...$component, 'source_sha256' => hash('sha256', $source)];
            if ($component['kind'] === 'class') {
                $class = 'Entelechy\\Architect\\View\\Components\\'.basename($component['source'], '.php');
                if (! class_exists($class)) {
                    throw new RuntimeException("Blade component class '{$class}' is unavailable.");
                }
                $constructor = (new ReflectionClass($class))->getConstructor();
                $item['class'] = $class;
                $item['constructor_options'] = $constructor !== null && $constructor->isPublic() ? $this->method($constructor) : null;
            } else {
                $item['props'] = $this->bladeProps->parse($source);
            }
            $components['blade'][] = $item;
        }

        return [
            'schema_version' => 1,
            'package_version' => InstalledVersions::isInstalled('entelechy/architect') ? InstalledVersions::getPrettyVersion('entelechy/architect') : null,
            'source' => 'Generated from installed package source; default expressions are lexical and are never evaluated.',
            'controls' => $fields,
            'components' => $components,
            'styles' => [
                'tokens' => $this->styles->discover('tokens', $filter),
                'hooks' => $this->styles->discover('hooks', $filter),
            ],
        ];
    }

    /** @param  ReflectionClass<object>  $class */
    private function isFluent(ReflectionMethod $method, ReflectionClass $class): bool
    {
        $type = $method->getReturnType();
        if ($type === null) {
            return false;
        }
        $name = (string) $type;

        return in_array($name, ['self', 'static', $class->getName(), '\\'.$class->getName()], true);
    }

    /** @return array<string, mixed> */
    private function method(ReflectionMethod $method): array
    {
        $defaults = array_filter(
            $method->getParameters(),
            static fn ($parameter): bool => $parameter->isDefaultValueAvailable(),
        ) === [] ? [] : $this->sourceDefaults->read($method);
        $parameters = [];
        foreach ($method->getParameters() as $parameter) {
            $hasDefault = $parameter->isDefaultValueAvailable();
            $expression = $defaults[$parameter->getName()] ?? null;
            if ($hasDefault && (! is_string($expression) || $expression === '')) {
                throw new RuntimeException("Cannot read source default for parameter \${$parameter->getName()}.");
            }
            $parameters[] = [
                'name' => $parameter->getName(),
                'type' => $parameter->getType() === null ? null : (string) $parameter->getType(),
                'by_reference' => $parameter->isPassedByReference(),
                'variadic' => $parameter->isVariadic(),
                'required' => ! $parameter->isOptional(),
                'has_default' => $hasDefault,
                'default_expression' => $expression,
            ];
        }

        return [
            'name' => $method->getName(),
            'summary' => $this->introspector->summary($method->getDocComment()),
            'return_type' => $method->getReturnType() === null ? null : (string) $method->getReturnType(),
            'parameters' => $parameters,
        ];
    }
}
