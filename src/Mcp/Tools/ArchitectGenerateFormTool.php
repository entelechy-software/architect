<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Mcp\Support\Scaffold\FieldSpecifications;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ArchitectGenerateFormTool extends Tool
{
    protected string $name = 'architect_generate_form';

    protected string $description = 'Generate a form definition as PHP source without writing files. Supports basic fields; configure persistence and validation before use.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'form_key' => $schema->string()->required()->description('Unique form key, e.g. member-form.'),
            'class_name' => $schema->string()->required()->description('PHP class name.'),
            'namespace' => $schema->string()->description('App namespace, defaults to App\\Components\\Forms.'),
            'fields' => $schema->array()->required()->items($schema->object([
                'name' => $schema->string()->required(),
                'type' => $schema->string()->required()->description('text, textarea, integer, decimal, date, datetime, checkbox or select.'),
                'label' => $schema->string(),
                'required' => $schema->boolean(),
                'options' => $schema->object(),
            ])),
        ];
    }

    public function handle(Request $request): Response
    {
        $key = $request->get('form_key');
        $class = $request->get('class_name');
        $namespace = $request->get('namespace', 'App\\Components\\Forms');
        if (! is_string($key) || ! preg_match('/^[a-z][a-z0-9_-]{0,79}$/', $key)
            || ! is_string($class) || ! FieldSpecifications::validPhpClass($class)
            || ! is_string($namespace) || ! FieldSpecifications::validAppNamespace($namespace)) {
            return Response::error('Invalid form_key, class_name or App namespace.');
        }
        try {
            $fields = FieldSpecifications::normalise($request->get('fields'));
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }
        $reservedImports = ['Architect', 'ArchitectFormDefinition', 'ProvidesFormDefinition'];
        foreach ($fields as $field) {
            $reservedImports[] = FieldSpecifications::TYPES[$field['type']]['class'];
        }
        if (in_array(strtolower($class), array_map('strtolower', $reservedImports), true)) {
            return Response::error('class_name conflicts with an imported class; choose a different name.');
        }
        $imports = [];
        $lines = [];
        foreach ($fields as $field) {
            $type = FieldSpecifications::TYPES[$field['type']];
            $imports[$type['class']] = 'use Entelechy\\Architect\\Forms\\Fields\\'.$type['class'].';';
            $line = '            '.$type['class'].'::make('.FieldSpecifications::literal($field['name']).')->label('.FieldSpecifications::literal($field['label']).')';
            $line .= $field['required'] ? '->required()' : '';
            $line .= $field['options'] !== [] ? '->options('.var_export($field['options'], true).')' : '';
            $lines[] = $line.',';
        }
        $imports = implode("\n", $imports);
        $items = implode("\n", $lines);
        $keyLiteral = FieldSpecifications::literal($key);
        $code = <<<PHP
<?php

declare(strict_types=1);

namespace {$namespace};

use Entelechy\\Architect\\Architect;
use Entelechy\\Architect\\Forms\\ArchitectFormDefinition;
use Entelechy\\Architect\\Forms\\Contracts\\ProvidesFormDefinition;
{$imports}

final class {$class} implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return Architect::form({$keyLiteral})
            ->structure([
{$items}
            ])
            ->saveUsing(static function (array \$data): void {
                throw new \\LogicException('Configure form persistence before use.');
            })
            ->build();
    }
}
PHP;

        return Response::json([
            'class' => $code,
            'file_path' => 'app/'.str_replace('\\', '/', substr($namespace, 4)).'/'.$class.'.php',
            'instructions' => ['Replace the throwing save callback with authorised persistence and configure validation.', 'Mount using <livewire:architect-form-engine definition-class="'.$namespace.'\\'.$class.'" />.'],
        ]);
    }
}
