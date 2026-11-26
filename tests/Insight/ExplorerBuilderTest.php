<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Insight;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Insight\Explorer\ExplorerBuilder;
use Entelechy\Architect\Insight\Explorer\ExplorerField;
use Entelechy\Architect\Insight\Explorer\ExplorerState;
use Entelechy\Architect\Interactive\Support\ClosurePayload;
use Entelechy\Architect\Tests\Fixtures\Insight\ExplorerOrder;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use LogicException;
use stdClass;

class ExplorerBuilderTest extends ExplorerTestCase
{
    public function test_it_needs_a_model_class_and_sane_arguments(): void
    {
        foreach ([
            fn () => Architect::explorer('Nope\\Missing'),
            fn () => Architect::explorer(stdClass::class),
            fn () => $this->explorer()->allowColumns(['a b']),
            fn () => $this->explorer()->allowColumns(['a;drop table x']),
            fn () => $this->explorer()->allowColumns(['a.b.c.d.e']),
            fn () => $this->explorer()->allowColumns([['nested']]),
            fn () => $this->explorer()->allowFilters(['status--']),
            fn () => $this->explorer()->allowGroups(['1status']),
            fn () => $this->explorer()->allowAggregates(['median']),
            fn () => $this->explorer()->maxRows(0),
            fn () => $this->explorer()->maxRows(ExplorerBuilder::MAX_ROWS_LIMIT + 1),
            fn () => $this->explorer()->perPage(0),
            fn () => $this->explorer()->perPage(201),
            fn () => $this->explorer()->name('has space'),
            fn () => $this->explorer()->defaultSort('id', 'sideways'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an InvalidArgumentException');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_keys_can_be_listed_or_labelled_and_builders_are_immutable(): void
    {
        $builder = Architect::explorer(ExplorerOrder::class)->allowColumns(['id', 'customer.name' => 'Customer', 'placed_on']);

        $this->assertSame(['id' => 'Id', 'customer.name' => 'Customer', 'placed_on' => 'Placed On'], $builder->getColumns());
        $this->assertSame('Customer', $builder->labelFor('customer.name'));
        $this->assertSame('Customer Company Name', $builder->labelFor('customer.company.name'));

        $changed = $builder->maxRows(5)->perPage(7)->permission('x.y')->title('Orders');
        $this->assertSame(1000, $builder->getMaxRows());
        $this->assertSame(5, $changed->getMaxRows());
        $this->assertSame(7, $changed->getPerPage());
        $this->assertSame('x.y', $changed->getPermission());
        $this->assertSame('Orders', $changed->getTitle());
        $this->assertSame('Explorer Order explorer', Architect::explorer(ExplorerOrder::class)->getTitle());
    }

    public function test_default_columns_are_limited_to_allowed_ones(): void
    {
        $builder = $this->explorer()->defaultColumns(['status', 'not-allowed', 'total']);

        $this->assertSame(['status', 'total'], $builder->getDefaultColumns());
        $this->assertSame(['status', 'total'], ExplorerState::defaults($builder)['columns']);
    }

    public function test_a_valid_explorer_validates(): void
    {
        $this->explorer()->validate();
        $this->addToAssertionCount(1);
    }

    public function test_it_needs_columns(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('allowColumns()');

        Architect::explorer(ExplorerOrder::class)->validate();
    }

    public function test_a_typo_is_reported_instead_of_showing_an_empty_column(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("'totl' is neither a column nor an accessor of ExplorerOrder");

        Architect::explorer(ExplorerOrder::class)->allowColumns(['totl'])->validate();
    }

    public function test_hidden_attributes_are_refused_everywhere(): void
    {
        foreach ([
            fn () => Architect::explorer(ExplorerOrder::class)->allowColumns(['internal_note']),
            fn () => $this->explorer()->allowFilters(['internal_note']),
            fn () => $this->explorer()->allowGroups(['internal_note']),
            fn () => $this->explorer()->allowColumns(['customer.api_token']),
        ] as $make) {
            try {
                $make()->validate();
                $this->fail('A hidden attribute was accepted');
            } catch (LogicException $e) {
                $this->assertStringContainsString('hidden', $e->getMessage());
            }
        }
    }

    public function test_only_one_to_one_relations_can_be_walked(): void
    {
        foreach (['lines.name', 'owner.name'] as $key) {
            try {
                Architect::explorer(ExplorerOrder::class)->allowColumns([$key])->validate();
                $this->fail("{$key} was accepted");
            } catch (LogicException $e) {
                $this->assertStringContainsString('one-to-one', $e->getMessage());
            }
        }
    }

    public function test_a_method_without_a_relation_return_type_is_never_called(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must declare a relation return type');

        Architect::explorer(ExplorerOrder::class)->allowColumns(['untyped.name'])->validate();
    }

    public function test_a_key_that_is_a_model_method_is_not_a_relation(): void
    {
        foreach (['delete.id', 'save.id', 'newQuery.id'] as $key) {
            try {
                Architect::explorer(ExplorerOrder::class)->allowColumns([$key])->validate();
                $this->fail("{$key} was accepted");
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(6, ExplorerOrder::count(), 'nothing was deleted');
    }

    public function test_depth_is_limited(): void
    {
        $this->expectException(LogicException::class);

        Architect::explorer(ExplorerOrder::class)->allowColumns(['customer.company.owner.name'])->validate();
    }

    public function test_filters_and_groups_must_be_usable_in_sql(): void
    {
        foreach ([
            fn () => $this->explorer()->allowFilters(['headline']),
            fn () => $this->explorer()->allowFilters(['meta']),
            fn () => $this->explorer()->allowGroups(['customer.name']),
            fn () => $this->explorer()->allowGroups(['headline']),
            fn () => $this->explorer()->defaultSort('customer.name'),
            fn () => $this->explorer()->defaultSort('quantity')->allowColumns(['id']),
        ] as $make) {
            try {
                $make()->validate();
                $this->fail('An unusable key was accepted');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_fields_know_what_they_can_be_used_for(): void
    {
        $schema = $this->explorer()->schema();

        $total = $schema->field('total');
        $this->assertSame(ExplorerField::NUMBER, $total->type);
        $this->assertTrue($total->isSortable() && $total->isGroupable() && $total->canAggregate('sum'));
        $this->assertFalse($total->canAggregate('median'));

        $this->assertSame(ExplorerField::BOOLEAN, $schema->field('paid')->type);
        $this->assertSame(ExplorerField::DATE, $schema->field('placed_on')->type);
        $this->assertSame(ExplorerField::DATETIME, $schema->field('shipped_at')->type);
        $this->assertSame(ExplorerField::STRING, $schema->field('status')->type);
        $this->assertSame(ExplorerField::NUMBER, $schema->field('quantity')->type);
        $this->assertTrue($schema->field('placed_on')->canAggregate('min'));
        $this->assertFalse($schema->field('placed_on')->canAggregate('sum'));
        $this->assertFalse($schema->field('status')->canAggregate('min'));

        $meta = $schema->field('meta');
        $this->assertSame(ExplorerField::OTHER, $meta->type);
        $this->assertFalse($meta->isFilterable() || $meta->isSortable() || $meta->isGroupable());

        $customer = $schema->field('customer.name');
        $this->assertTrue($customer->isRelated() && $customer->isFilterable());
        $this->assertFalse($customer->isSortable() || $customer->isGroupable() || $customer->canAggregate('min'));
        $this->assertSame(['customer', 'company'], $schema->field('customer.company.name')->relations);

        $headline = $schema->field('headline');
        $this->assertFalse($headline->database || $headline->isFilterable() || $headline->isSortable());
    }

    public function test_the_definition_survives_the_payload_with_its_closures(): void
    {
        $builder = $this->explorer()->permission('reports.explore')->maxRows(77)->name('orders')->scoped(fn (Builder $query) => $query->where('status', 'paid'));

        $copy = ExplorerBuilder::fromPayload(ClosurePayload::decode($builder->toPayload()));

        $this->assertSame($builder->getColumns(), $copy->getColumns());
        $this->assertSame($builder->getFilters(), $copy->getFilters());
        $this->assertSame(['count', 'sum', 'avg', 'min', 'max'], $copy->getAggregates());
        $this->assertSame(77, $copy->getMaxRows());
        $this->assertSame('reports.explore', $copy->getPermission());
        $this->assertSame('orders', $copy->getName());
        $this->assertCount(1, $copy->getScopes());
        $this->assertSame(3, $this->explore([], $copy)->total);
    }

    public function test_a_closure_that_cannot_be_serialised_is_explained(): void
    {
        $builder = $this->explorer()->scoped(fn (Builder $query) => $query->where('status', 'a'))->scoped(fn (Builder $query) => $query->where('status', 'b'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('same parameters');

        $builder->toPayload();
    }

    public function test_it_renders_the_livewire_component(): void
    {
        $html = (string) $this->explorer();

        $this->assertStringContainsString('wire:snapshot', $html);
        $this->assertStringContainsString('arch-explorer', $html);
        $this->assertStringContainsString('Explorer Order explorer', $html);
    }

    public function test_rendering_a_broken_definition_throws_instead_of_drawing_an_empty_table(): void
    {
        $this->expectException(LogicException::class);

        (string) Architect::explorer(ExplorerOrder::class)->allowColumns(['nope']);
    }
}
