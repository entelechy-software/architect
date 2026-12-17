<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Access\Approvals\ApprovalRequest;
use Entelechy\Architect\Access\Roles\RolePermissionResolver;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\Access\AccessTestCase;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrder;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderTable;
use Entelechy\Architect\Webhooks\WebhookDelivery;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/**
 * A toggle switch is an edit like any other: it goes through the data model, can be held for approval, and is
 * announced to webhooks. It used to be a raw UPDATE that skipped all three.
 */
final class ToggleColumnTest extends AccessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('gov_orders', function ($table): void {
            $table->id();
            $table->string('name');
            $table->integer('amount')->default(0);
            $table->boolean('active')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        GovOrder::create(['name' => 'First', 'amount' => 10, 'active' => false]);

        $this->roles([
            'clerk' => ['permissions' => ['orders.read', 'orders.create', 'orders.modify', 'orders.remove']],
            'viewer' => ['permissions' => ['orders.read']],
        ]);
        config(['architect.permissions.resolver' => RolePermissionResolver::class, 'architect.webhooks.allow_private_hosts' => true]);
        $this->app->forgetInstance(PermissionResolver::class);
        $this->actingAs($this->user(['name' => 'Clara', 'role' => 'clerk']));
        Queue::fake();
    }

    public function test_the_toggle_flips_the_value_through_the_model(): void
    {
        $touched = 0;
        GovOrder::updated(function () use (&$touched): void {
            $touched++;
        });

        Livewire::test(Engine::class, ['definitionClass' => ToggleOrderTable::class])->call('toggleColumn', 'active', 1);
        $this->assertTrue((bool) GovOrder::find(1)->active);

        Livewire::test(Engine::class, ['definitionClass' => ToggleOrderTable::class])->call('toggleColumn', 'active', 1);
        $this->assertFalse((bool) GovOrder::find(1)->active);

        $this->assertSame(2, $touched, 'model events fire, so observers and timestamps see the change');
    }

    public function test_the_toggle_is_held_when_the_table_asks_for_approval(): void
    {
        Livewire::test(Engine::class, ['definitionClass' => ToggleApprovalTable::class])->call('toggleColumn', 'active', 1);

        $this->assertFalse((bool) GovOrder::find(1)->active);
        $this->assertSame(['active' => true], ApprovalRequest::query()->sole()->payload);
    }

    public function test_the_toggle_sends_an_updated_webhook(): void
    {
        Livewire::test(Engine::class, ['definitionClass' => ToggleWebhookTable::class])->call('toggleColumn', 'active', 1);

        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame('gov_orders.updated', $delivery->event);
        $this->assertSame(['active' => true], $delivery->payload['data']['changes']);
    }

    public function test_someone_without_modify_cannot_toggle(): void
    {
        $this->actingAs($this->user(['name' => 'Vic', 'role' => 'viewer']));

        try {
            Livewire::test(Engine::class, ['definitionClass' => ToggleOrderTable::class])->call('toggleColumn', 'active', 1);
        } catch (\Throwable) {
            // Refused, one way or another.
        }

        $this->assertFalse((bool) GovOrder::find(1)->active);
    }
}

class ToggleOrderTable extends GovOrderTable
{
    public static function builder(): TableBuilder
    {
        return parent::builder()->column(Column::make('active')->label('Active')->type('boolean')->toggleable());
    }

    public static function definition(): ArchitectTableDefinition
    {
        return static::builder()->build();
    }
}

final class ToggleApprovalTable extends ToggleOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->requiresApproval(true, 'orders.approve')->build();
    }
}

final class ToggleWebhookTable extends ToggleOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->webhook('https://receiver.test/hook', secret: 'table-secret')->build();
    }
}
