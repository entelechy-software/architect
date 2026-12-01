<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Tools;

use Entelechy\Architect\Mcp\Support\Scaffold\FieldSpecifications;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ArchitectScaffoldTableTool extends Tool
{
    protected string $name = 'architect_scaffold_table';

    protected string $description = 'Generate table definition, Eloquent model, data-model adapter and migration source without writing files.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'module' => $schema->string()->required()->description('PascalCase module name.'),
            'entity' => $schema->string()->required()->description('PascalCase singular model name.'),
            'table_name' => $schema->string()->description('Optional snake_case database table.'),
            'fields' => $schema->array()->required()->items($schema->object([
                'name' => $schema->string()->required(),
                'type' => $schema->string()->required()->description('text, textarea, integer, decimal, date, datetime, checkbox or select.'),
                'label' => $schema->string(),
                'required' => $schema->boolean(),
                'sortable' => $schema->boolean(),
                'options' => $schema->object(),
            ])),
        ];
    }

    public function handle(Request $request): Response
    {
        $module = $request->get('module');
        $entity = $request->get('entity');
        if (! is_string($module) || ! FieldSpecifications::validAppNamespace('App\\'.$module)
            || ! is_string($entity) || ! FieldSpecifications::validPhpClass($entity) || strtolower($entity) === 'model') {
            return Response::error('module and entity must be PascalCase alphanumeric identifiers.');
        }
        $table = $request->get('table_name', Str::snake(Str::plural($entity)));
        if (! is_string($table) || ! preg_match('/^[a-z][a-z0-9_]{0,62}$/', $table)) {
            return Response::error('table_name must be a snake_case database identifier of at most 63 characters.');
        }
        try {
            $fields = FieldSpecifications::normalise($request->get('fields'));
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }

        $columns = [];
        $migrationColumns = [];
        $fillable = [];
        foreach ($fields as $field) {
            $type = FieldSpecifications::TYPES[$field['type']];
            $name = FieldSpecifications::literal($field['name']);
            $rules = ($field['required'] ? 'required|' : 'nullable|').$type['rule'];
            $column = '            ->column(Column::make('.$name.')->label('.FieldSpecifications::literal($field['label']).')->type('.FieldSpecifications::literal($type['column']).')->rules('.FieldSpecifications::literal($rules).')';
            $column .= $field['sortable'] ? '->sortable()' : '';
            $column .= $field['type'] === 'text' ? '->searchable()' : '';
            $column .= $field['options'] !== [] ? '->options('.var_export($field['options'], true).')' : '';
            $columns[] = $column.')';
            $migrationColumns[] = '            $table->'.$type['migration'].'('.$name.')'.($field['required'] ? '' : '->nullable()').';';
            $fillable[] = $name;
        }
        $columnCode = implode("\n", $columns);
        $migrationCode = implode("\n", $migrationColumns);
        $fillableCode = implode(', ', $fillable);
        $tableLiteral = FieldSpecifications::literal($table);
        $permission = Str::snake($module);
        $definition = <<<PHP
<?php

declare(strict_types=1);

namespace App\\Modules\\{$module}\\Components\\Tables;

use App\\Modules\\{$module}\\Models\\{$entity}DataModel;
use Entelechy\\Architect\\Architect;
use Entelechy\\Architect\\Table\\ArchitectTableDefinition;
use Entelechy\\Architect\\Table\\Column;
use Entelechy\\Architect\\Table\\Contracts\\ProvidesTableDefinition;

final class {$entity}TableDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return Architect::table()
            ->title('{$entity}')
            ->model({$entity}DataModel::class)
            ->permissions(read: '{$permission}.read', create: '{$permission}.create', modify: '{$permission}.modify', remove: '{$permission}.remove')
            ->formMode(create: 'slide-over', modify: 'slide-over')
            ->column(Column::make('id')->label('ID')->sortable())
{$columnCode}
            ->paginate(25)
            ->build();
    }
}
PHP;
        $model = <<<PHP
<?php

declare(strict_types=1);

namespace App\\Modules\\{$module}\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class {$entity} extends Model
{
    protected \$table = {$tableLiteral};

    protected \$fillable = [{$fillableCode}];
}
PHP;
        $adapter = <<<PHP
<?php

declare(strict_types=1);

namespace App\\Modules\\{$module}\\Models;

use Entelechy\\Architect\\Table\\AbstractEloquentDataModel;

class {$entity}DataModel extends AbstractEloquentDataModel
{
    public function modelClass(): string
    {
        return {$entity}::class;
    }
}
PHP;
        $migration = <<<PHP
<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create({$tableLiteral}, function (Blueprint \$table): void {
            \$table->id();
{$migrationCode}
            \$table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists({$tableLiteral});
    }
};
PHP;

        return Response::json([
            'table_definition' => $definition,
            'model' => $model,
            'data_model' => $adapter,
            'migration' => $migration,
            'instructions' => [
                "Place classes under app/Modules/{$module}; place migration in database/migrations with a unique timestamp.",
                'Configure an enforcing permission resolver or policy and review validation before use; Architect defaults to allow-all.',
                "Mount with <livewire:architect-engine definition-class=\"App\\Modules\\{$module}\\Components\\Tables\\{$entity}TableDefinition\" />.",
            ],
        ]);
    }
}
