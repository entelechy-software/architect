<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Access\Roles\RolePermissionResolver;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Contracts\TenantResolver;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Permissions\PermissionGate;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tenancy\Concerns\ScopedToTenant;
use Entelechy\Architect\Tenancy\Contracts\HasTenantScope;
use Entelechy\Architect\Tenancy\TenantContext;
use Entelechy\Architect\Tests\Access\AccessTestCase;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderModel;
use Entelechy\Architect\Tests\Tenancy\FakeTenantResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/**
 * The lookup endpoint reads another table on a table's behalf, so it must ask for the same right as reading the
 * table, accept only table definitions, and keep to the current tenant.
 */
final class LookupEndpointTest extends AccessTestCase
{
    public static bool $constructed = false;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('lookup_widgets', function ($table): void {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
        });

        LookupWidget::query()->create(['tenant_id' => 'tenant-a', 'name' => 'Alpha widget']);
        LookupWidget::query()->create(['tenant_id' => 'tenant-b', 'name' => 'Bravo widget']);

        $this->roles(['reader' => ['permissions' => ['orders.read']], 'stranger' => ['permissions' => []]]);
        config(['architect.permissions.resolver' => RolePermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);
        $this->app->forgetInstance(PermissionGate::class);
        self::$constructed = false;
    }

    private function lookup(string $definition, string $column = 'widget_id', array $query = []): TestResponse
    {
        return $this->getJson(route('architect.lookup', ['definition' => $definition, 'column' => $column] + $query));
    }

    private function names(TestResponse $response): array
    {
        return array_column($response->assertOk()->json(), 'text');
    }

    public function test_a_reader_gets_the_lookup_rows(): void
    {
        $this->actingAs($this->user(['roles' => ['reader']]));

        $this->assertSame(['Alpha widget', 'Bravo widget'], $this->names($this->lookup(LookupTableDefinition::class)));
    }

    public function test_someone_who_cannot_read_the_table_is_refused(): void
    {
        $this->actingAs($this->user(['roles' => ['stranger']]));

        $this->lookup(LookupTableDefinition::class)->assertForbidden();
        $this->lookup(LookupTableDefinition::class, query: ['id' => 1])->assertForbidden();
    }

    public function test_a_class_that_is_not_a_table_definition_is_never_built(): void
    {
        $this->actingAs($this->user(['roles' => ['reader']]));

        $this->lookup(NotADefinition::class)->assertNotFound();
        $this->assertFalse(self::$constructed);
    }

    public function test_a_model_rule_keeps_to_the_current_tenant(): void
    {
        $this->app->instance(TenantResolver::class, new FakeTenantResolver(new TenantContext(identifier: 'tenant-a')));
        $this->actingAs($this->user(['roles' => ['reader']]));

        $this->assertSame(['Alpha widget'], $this->names($this->lookup(LookupModelRuleDefinition::class)));
        $this->assertSame([], $this->lookup(LookupModelRuleDefinition::class, query: ['id' => 2])->assertOk()->json());
        $this->assertSame(['Alpha widget'], $this->names($this->lookup(LookupModelRuleDefinition::class, query: ['ids' => [1, 2]])));
    }

    public function test_a_bare_table_rule_is_refused_under_row_level_tenancy(): void
    {
        $this->app->instance(TenantResolver::class, new FakeTenantResolver(new TenantContext(identifier: 'tenant-a')));
        $this->actingAs($this->user(['roles' => ['reader']]));

        $this->lookup(LookupTableDefinition::class)->assertStatus(422);
    }
}

final class LookupWidget extends Model implements HasTenantScope
{
    use ScopedToTenant;

    protected $table = 'lookup_widgets';

    protected $guarded = [];

    public $timestamps = false;
}

final class LookupTableDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Orders')
            ->model(GovOrderModel::class)
            ->permissions(read: 'orders.read', create: 'orders.create', modify: 'orders.modify', remove: 'orders.remove')
            ->column(Column::make('name')->label('Name')->type('text'))
            ->column(Column::make('widget_id')->label('Widget')->type('select')->rules('required|exists:lookup_widgets,id'))
            ->build();
    }
}

final class LookupModelRuleDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Orders')
            ->model(GovOrderModel::class)
            ->permissions(read: 'orders.read', create: 'orders.create', modify: 'orders.modify', remove: 'orders.remove')
            ->column(Column::make('name')->label('Name')->type('text'))
            ->column(Column::make('widget_id')->label('Widget')->type('select')->rules('required|exists:'.LookupWidget::class.',id'))
            ->build();
    }
}

final class NotADefinition
{
    public function __construct()
    {
        LookupEndpointTest::$constructed = true;
    }

    public static function definition(): never
    {
        throw new \LogicException('Must not be reached.');
    }
}
