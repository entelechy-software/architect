<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Navigator\Items\Tab;
use Entelechy\Architect\Navigator\NavigatorBuilder;
use Entelechy\Architect\Table\AbstractEloquentDataModel;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Filters\SelectFilter;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Drawer\Utils;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\Test;

final class VirtualizedTableTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('arch_virtual_rows', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('status');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->timestamps();
        });

        DB::table('arch_virtual_rows')->insert(array_map(
            static fn (int $id): array => [
                'id' => $id,
                'name' => sprintf('Record %03d', $id),
                'status' => $id % 2 === 0 ? 'active' : 'inactive',
                'parent_id' => match ($id) {
                    2, 3 => 1,
                    4 => 2,
                    11 => 1,
                    default => null,
                },
                'created_at' => now(),
                'updated_at' => now(),
            ],
            range(1, 100),
        ));
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('arch_virtual_rows');

        parent::tearDown();
    }

    #[Test]
    public function it_renders_stably_keyed_read_only_rows_with_a_bounded_viewport(): void
    {
        $html = Livewire::test(Engine::class, ['definitionClass' => VirtualizedRowsTable::class])->html();

        self::assertStringContainsString('data-arch-windowed-table', $html);
        self::assertStringContainsString('architectVirtualTableRows(', $html);
        self::assertStringContainsString('max-height:calc(40*48px + 2.75rem)', $html);
        self::assertSame(100, preg_match_all('/data-arch-windowed-row/', $html));
        self::assertSame(1, preg_match('/data-arch-windowed-key="1"/', $html));
        self::assertStringContainsString('Record 001', $html);
        self::assertStringContainsString('Record 100', $html);
    }

    #[Test]
    public function table_navigator_layout_places_navigation_around_the_real_table(): void
    {
        foreach (['top', 'bottom', 'left', 'right'] as $position) {
            config()->set('test.navigator_position', $position);
            $html = Livewire::test(Engine::class, ['definitionClass' => NavigatorPositionTable::class])->html();
            $document = new \DOMDocument;
            @$document->loadHTML($html);
            $xpath = new \DOMXPath($document);
            $layout = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " arch-navigator-layout ")]')->item(0);
            self::assertNotNull($layout);
            self::assertSame($position, $layout->attributes?->getNamedItem('data-position')?->nodeValue);
            $children = $xpath->query('./div', $layout);
            self::assertCount(2, $children);
            $first = $children->item(0);
            $second = $children->item(1);
            self::assertNotNull($first);
            self::assertNotNull($second);
            $navFirst = in_array($position, ['top', 'left'], true);
            self::assertStringContainsString('arch-navigator-layout__'.($navFirst ? 'nav' : 'content'), $first->attributes?->getNamedItem('class')?->nodeValue ?? '');
            self::assertStringContainsString('arch-navigator-layout__'.($navFirst ? 'content' : 'nav'), $second->attributes?->getNamedItem('class')?->nodeValue ?? '');
            self::assertStringContainsString('Navigation example', $layout->textContent);
            self::assertStringContainsString('Record 001', $layout->textContent);
        }
    }

    #[Test]
    public function bound_toolbar_updates_only_its_mapped_table_and_receives_table_state(): void
    {
        $table = Livewire::test(Engine::class, ['definitionClass' => ToolbarBoundTable::class])
            ->set('search', 'Record 002')
            ->assertDispatched('architect:toolbar:receive-state', toolbarKey: 'records-toolbar', state: [
                'search.query' => 'Record 002', 'radio.status' => 'active',
            ])
            ->dispatch('architect:toolbar:request-state', toolbarKey: 'records-toolbar', boundTarget: ToolbarBoundTable::class)
            ->assertDispatched('architect:toolbar:receive-state', toolbarKey: 'records-toolbar', state: [
                'search.query' => 'Record 002', 'radio.status' => 'active',
            ])->call('announceToolbarState')
            ->assertDispatched('architect:toolbar:receive-state', toolbarKey: 'records-toolbar', state: [
                'search.query' => 'Record 002', 'radio.status' => 'active',
            ])->assertSee('toolbarBound:            true', false);

        $state = ['searchValues' => ['query' => 'Record 003'], 'radioValues' => ['status' => 'inactive']];
        $table->dispatch('architect:toolbar:bound-changed', [
            'toolbarKey' => 'records-toolbar', 'boundTarget' => ToolbarBoundTable::class, 'state' => $state,
        ])->assertSet('search', 'Record 003')->assertSet('filters.status', 'inactive')
            ->assertSee('Record 003')->assertDontSee('Record 002');
        $table->dispatch('architect:toolbar:bound-changed', [
            'toolbarKey' => 'another-toolbar', 'boundTarget' => ToolbarBoundTable::class,
            'state' => ['searchValues' => ['query' => 'wrong'], 'radioValues' => ['status' => 'active']],
        ])->assertSet('search', 'Record 003')->assertSet('filters.status', 'inactive');
        $table->dispatch('architect:toolbar:bound-changed', [
            'toolbarKey' => 'records-toolbar', 'boundTarget' => VirtualizedRowsTable::class,
            'state' => ['searchValues' => ['query' => 'wrong'], 'radioValues' => ['status' => 'active']],
        ])->assertSet('search', 'Record 003');
        $table->call('setFilter', 'status', 'active')
            ->assertDispatched('architect:toolbar:receive-state', toolbarKey: 'records-toolbar', state: [
                'search.query' => 'Record 003', 'radio.status' => 'active',
            ]);
    }

    #[Test]
    public function invalid_toolbar_filter_values_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid bound toolbar option');
        Livewire::test(Engine::class, ['definitionClass' => ToolbarBoundTable::class])
            ->dispatch('architect:toolbar:bound-changed', [
                'toolbarKey' => 'records-toolbar', 'boundTarget' => ToolbarBoundTable::class,
                'state' => ['searchValues' => ['query' => ''], 'radioValues' => ['status' => 'forged']],
            ]);
    }

    #[Test]
    public function toolbar_bindings_reject_invalid_mappings_and_undeclared_filters(): void
    {
        foreach ([
            ['search.query' => ['not a string']],
            ['search.one' => 'search', 'search.two' => 'search'],
            ['toggle.active' => 'search'],
        ] as $mapping) {
            try {
                TableBuilder::make()->toolbarBinding('records-toolbar', $mapping);
                self::fail('Invalid toolbar mapping was accepted.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must be a declared select filter');
        VirtualizedRowsBase::builder()
            ->toolbarBinding('records-toolbar', ['radio.unknown' => 'filter.unknown'])
            ->build();
    }

    #[Test]
    public function bound_state_requests_are_rejected_after_read_permission_is_revoked(): void
    {
        $resolver = new class implements PermissionResolver
        {
            public bool $allowed = true;

            public function can(?Authenticatable $user, string $node): bool
            {
                return $this->allowed;
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return $this->allowed;
            }
        };
        $this->app->instance(PermissionResolver::class, $resolver);
        $table = Livewire::test(Engine::class, ['definitionClass' => ToolbarBoundTable::class]);
        $other = Livewire::test(Engine::class, ['definitionClass' => ToolbarBoundTable::class]);
        $resolver->allowed = false;

        $table->dispatch('architect:toolbar:request-state', toolbarKey: 'records-toolbar', boundTarget: ToolbarBoundTable::class)
            ->assertForbidden();
        $other->dispatch('architect:toolbar:bound-changed', [
            'toolbarKey' => 'records-toolbar', 'boundTarget' => ToolbarBoundTable::class,
            'state' => ['searchValues' => ['query' => 'Record'], 'radioValues' => ['status' => 'active']],
        ])->assertForbidden();
    }

    #[Test]
    public function embedded_tables_ignore_url_state_and_do_not_register_url_effects(): void
    {
        $query = ['q' => 'Record 003', 'f' => ['status' => 'inactive'], 'page' => '1'];
        $embedded = Livewire::withQueryParams($query)->test(Engine::class, [
            'definitionClass' => ToolbarBoundTable::class, 'embedded' => true,
        ])->assertSet('search', '')->assertSet('filters.status', 'active')->assertSet('page', 1);
        $embeddedEffects = Utils::extractAttributeDataFromHtml($embedded->html(), 'wire:effects');
        self::assertArrayNotHasKey('url', $embeddedEffects);

        $standalone = Livewire::withQueryParams($query)->test(Engine::class, [
            'definitionClass' => ToolbarBoundTable::class,
        ])->assertSet('search', 'Record 003')->assertSet('filters.status', 'inactive')->assertSet('page', 1);
        $standaloneEffects = Utils::extractAttributeDataFromHtml($standalone->html(), 'wire:effects');
        self::assertSame(['search', 'filters', 'sortColumn', 'sortDirection', 'page', 'includeArchived'], array_keys($standaloneEffects['url']));
    }

    #[Test]
    public function virtualized_rows_follow_search_filters_sort_and_pagination_without_losing_selection(): void
    {
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        Livewire::test(Engine::class, ['definitionClass' => VirtualizedRowsInteractiveTable::class])
            ->assertSee('CSV')
            ->assertSee('architectLiveRefresh(')
            ->call('toggleSelect', 2)
            ->assertSet('selected', [2])
            ->set('search', 'Record 002')
            ->assertSee('Record 002')
            ->assertDontSee('Record 001')
            ->assertSet('selected', [2])
            ->set('search', '')
            ->call('setFilter', 'status', 'active')
            ->assertSee('Record 002')
            ->assertDontSee('Record 001')
            ->call('toggleSort', 'name')
            ->assertSet('sortColumn', 'name')
            ->call('gotoPage', 2)
            ->assertSee('Record 022')
            ->assertDontSee('Record 002')
            ->assertSee('data-arch-windowed-table')
            ->assertSet('selected', [2]);
    }

    #[Test]
    public function live_refresh_replaces_the_current_virtualized_page(): void
    {
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $component = Livewire::test(Engine::class, ['definitionClass' => VirtualizedRowsInteractiveTable::class])
            ->assertSee('Record 001')
            ->assertSeeHtml('data-arch-windowed-table');

        DB::table('arch_virtual_rows')->where('id', 1)->update(['name' => 'Updated record']);

        $component
            ->call('refresh')
            ->assertSee('Updated record')
            ->assertDontSee('Record 001');
    }

    #[Test]
    public function virtualized_rows_require_pagination_and_a_read_only_ungrouped_definition(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('requires paginate()');
        VirtualizedRowsBase::builder(false)->readOnly()->virtualizeRows()->build();
    }

    #[Test]
    public function virtualized_rows_reject_editing_and_grouping_instead_of_claiming_support(): void
    {
        try {
            VirtualizedRowsBase::builder()->paginate(50)->virtualizeRows()->build();
            self::fail('Editable rows must be rejected.');
        } catch (LogicException $exception) {
            self::assertStringContainsString('requires modifiable(false)', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('cannot be combined with groupBy()');
        VirtualizedRowsBase::builder()
            ->readOnly()
            ->paginate(50)
            ->groupBy('name')
            ->virtualizeRows()
            ->build();
    }

    #[Test]
    public function virtual_row_window_configuration_is_bounded(): void
    {
        foreach ([
            static fn () => VirtualizedRowsBase::builder()->virtualizeRows(23),
            static fn () => VirtualizedRowsBase::builder()->virtualizeRows(48, 9),
            static fn () => VirtualizedRowsBase::builder()->virtualizeRows(48, 8, 41),
        ] as $invalid) {
            try {
                $invalid();
                self::fail('Invalid virtual row settings must be rejected.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function configurable_empty_state_renders_escaped_title_and_description(): void
    {
        DB::table('arch_virtual_rows')->delete();

        $html = Livewire::test(Engine::class, ['definitionClass' => VirtualizedRowsEmptyTable::class])->html();

        self::assertStringContainsString('No records match this view', $html);
        self::assertStringContainsString('Try clearing one or more filters.', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    #[Test]
    public function expandable_details_render_for_one_row_and_close_on_toggle(): void
    {
        $this->app['view']->addNamespace('phase4', __DIR__.'/Fixtures/Views');

        Livewire::test(Engine::class, ['definitionClass' => VirtualizedRowsDetailsTable::class])
            ->assertSee('View details')
            ->assertDontSee('Details: Record 001')
            ->call('toggleRowDetails', 1)
            ->assertSet('expandedRowDetailsId', 1)
            ->assertSee('Details: Record 001')
            ->assertSeeHtml('aria-expanded="true"')
            ->call('toggleRowDetails', 2)
            ->assertSet('expandedRowDetailsId', 2)
            ->assertDontSee('Details: Record 001')
            ->assertSee('Details: Record 002')
            ->call('toggleRowDetails', 2)
            ->assertSet('expandedRowDetailsId', null)
            ->assertDontSee('Details: Record 002');
    }

    #[Test]
    public function virtualized_rows_reject_expandable_details(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('cannot be combined with detailsView()');

        VirtualizedRowsBase::builder()
            ->readOnly()
            ->paginate(100)
            ->detailsView('phase4::row-details')
            ->virtualizeRows()
            ->build();
    }

    #[Test]
    public function grouped_column_headers_render_accessible_group_cells(): void
    {
        Livewire::test(Engine::class, ['definitionClass' => VirtualizedRowsGroupedHeadersTable::class])
            ->assertSee('Record information')
            ->assertSeeHtml('colspan="2"')
            ->assertSeeHtml(':colspan="[&quot;name&quot;,&quot;id&quot;].filter(key => !isColHidden(key)).length"')
            ->assertSeeHtml('scope="colgroup"')
            ->assertSeeHtml('class="arch-table-column-header--grouped"')
            ->assertSeeHtml('aria-sort="none"');
    }

    #[Test]
    public function fixed_columns_render_on_both_logical_edges(): void
    {
        Livewire::test(Engine::class, ['definitionClass' => VirtualizedRowsFixedColumnsTable::class])
            ->assertSeeHtml('class="arch-table-column--fixed-start"')
            ->assertSeeHtml('class="arch-table-column--fixed-end"')
            ->assertSeeHtml('data-arch-fixed-column="name"')
            ->assertSeeHtml('architectFixedTableColumns()');
    }

    #[Test]
    public function multiple_fixed_columns_per_edge_require_adjacent_column_order(): void
    {
        $definition = TableBuilder::make()
            ->title('Multiple fixed records')
            ->model(VirtualizedRowsDataModel::class)
            ->permissions(read: 'records.read', create: 'records.create', modify: 'records.modify', remove: 'records.remove')
            ->hideId()
            ->column(Column::make('name')->fixed('start'))
            ->column(Column::make('parent_id')->fixed('start'))
            ->column(Column::make('created_at')->fixed('end'))
            ->column(Column::make('updated_at')->fixed('end'))
            ->readOnly()
            ->build();

        self::assertCount(4, $definition->columns);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("fixed('start') columns must be adjacent");
        TableBuilder::make()
            ->title('Non-adjacent fixed records')
            ->model(VirtualizedRowsDataModel::class)
            ->permissions(read: 'records.read', create: 'records.create', modify: 'records.modify', remove: 'records.remove')
            ->hideId()
            ->column(Column::make('name')->fixed('start'))
            ->column(Column::make('id'))
            ->column(Column::make('parent_id')->fixed('start'))
            ->readOnly()
            ->build();
    }

    #[Test]
    public function hierarchical_rows_order_children_and_collapse_them_accessibly(): void
    {
        $component = Livewire::test(Engine::class, ['definitionClass' => VirtualizedRowsHierarchicalTable::class]);
        $html = $component->html();
        $positions = array_map(
            static fn (string $record): int|false => strpos($html, $record),
            ['Record 001', 'Record 002', 'Record 004', 'Record 003'],
        );

        self::assertSame($positions, array_values(array_filter($positions, static fn (int|false $position): bool => $position !== false)));
        self::assertLessThan($positions[2], $positions[1]);
        $component
            ->assertSeeHtml('aria-expanded="true"')
            ->assertSeeHtml('data-arch-hierarchy-depth="2"')
            ->call('toggleHierarchyRow', 1)
            ->assertSet('collapsedHierarchyRows', ['1'])
            ->assertSee('Record 001')
            ->assertSeeHtml('aria-expanded="false"')
            ->assertSee('Expand child rows')
            ->assertDontSee('Record 002')
            ->assertDontSee('Record 003')
            ->call('toggleHierarchyRow', 1)
            ->assertSet('collapsedHierarchyRows', [])
            ->assertSee('Record 004');
    }

    #[Test]
    public function a_parent_outside_the_current_page_leaves_the_row_at_the_root(): void
    {
        Livewire::test(Engine::class, ['definitionClass' => VirtualizedRowsPagedHierarchyTable::class])
            ->call('gotoPage', 2)
            ->assertSee('Record 011')
            ->assertSeeHtml('data-arch-hierarchy-depth="0"')
            ->assertDontSee('data-arch-hierarchy-depth="1"');
    }

    #[Test]
    public function hierarchical_rows_reject_grouping_and_virtualization(): void
    {
        try {
            VirtualizedRowsBase::builder()
                ->readOnly()
                ->paginate(100)
                ->groupBy('name')
                ->hierarchicalRows()
                ->build();
            self::fail('Grouped hierarchies must be rejected.');
        } catch (LogicException $exception) {
            self::assertStringContainsString('cannot be combined with groupBy()', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('cannot be combined with virtualizeRows()');
        VirtualizedRowsBase::builder()
            ->readOnly()
            ->paginate(100)
            ->hierarchicalRows()
            ->virtualizeRows()
            ->build();
    }

    #[Test]
    public function adjacent_equal_body_cells_merge_within_the_current_page(): void
    {
        $html = Livewire::test(Engine::class, ['definitionClass' => VirtualizedRowsMergedTable::class])->html();

        self::assertStringContainsString('rowspan="2"', $html);
        self::assertSame(6, preg_match_all('/<td[^>]*x-show="!isColHidden\(\'parent_id\'\)"/', $html));
    }

    #[Test]
    public function merged_body_cells_reject_variable_height_and_interactive_combinations(): void
    {
        try {
            VirtualizedRowsMergedTable::builder()
                ->readOnly()
                ->paginate(100)
                ->virtualizeRows()
                ->build();
            self::fail('Merged rows must reject fixed-height virtualization.');
        } catch (LogicException $exception) {
            self::assertStringContainsString('mergeAdjacent() cannot be combined', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('requires a read-only display column');
        TableBuilder::make()
            ->title('Interactive merged records')
            ->model(VirtualizedRowsDataModel::class)
            ->permissions(read: 'records.read', create: 'records.create', modify: 'records.modify', remove: 'records.remove')
            ->hideId()
            ->column(Column::make('parent_id')->type('checkbox')->mergeAdjacent())
            ->readOnly()
            ->build();
    }
}

abstract class VirtualizedRowsBase implements ProvidesTableDefinition
{
    public static function builder(bool $paginate = true): TableBuilder
    {
        $builder = TableBuilder::make()
            ->title('Virtualized records')
            ->model(VirtualizedRowsDataModel::class)
            ->permissions(read: 'records.read', create: 'records.create', modify: 'records.modify', remove: 'records.remove')
            ->column(Column::make('name')->label('Name')->sortable());

        return $paginate ? $builder->paginate(100) : $builder;
    }

    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->readOnly()->virtualizeRows()->build();
    }
}

final class VirtualizedRowsTable extends VirtualizedRowsBase {}

final class NavigatorPositionTable extends VirtualizedRowsBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->readOnly()->navigator(
            NavigatorBuilder::make()->type('sidebar')->position(config('test.navigator_position'))
                ->tab(Tab::make('Navigation example')->href('/example'))->build(),
        )->build();
    }
}

final class ToolbarBoundTable extends VirtualizedRowsBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->readOnly()->filter(SelectFilter::make('status')->options(['active' => 'Active', 'inactive' => 'Inactive']))
            ->defaultFilters(['status' => 'active'])
            ->toolbarBinding('records-toolbar', ['search.query' => 'search', 'radio.status' => 'filter.status'])
            ->build();
    }
}

final class VirtualizedRowsInteractiveTable implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Interactive virtualized records')
            ->model(VirtualizedRowsDataModel::class)
            ->permissions(read: 'records.read', create: 'records.create', modify: 'records.modify', remove: 'records.remove')
            ->column(Column::make('name')->searchable()->sortable())
            ->filter(SelectFilter::make('status')->options(['active' => 'Active', 'inactive' => 'Inactive']))
            ->readOnly()
            ->bulkActions(copy: ['options' => ['clipboard' => true]])
            ->exportable(['csv'])
            ->liveRefresh(seconds: 15)
            ->paginate(10)
            ->virtualizeRows()
            ->build();
    }
}

final class VirtualizedRowsEmptyTable extends VirtualizedRowsBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()
            ->emptyState('No records match this view', '<script>alert(1)</script> Try clearing one or more filters.')
            ->readOnly()
            ->build();
    }
}

final class VirtualizedRowsDetailsTable extends VirtualizedRowsBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()
            ->readOnly()
            ->detailsView('phase4::row-details')
            ->build();
    }
}

final class VirtualizedRowsGroupedHeadersTable implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Grouped records')
            ->model(VirtualizedRowsDataModel::class)
            ->permissions(read: 'records.read', create: 'records.create', modify: 'records.modify', remove: 'records.remove')
            ->hideId()
            ->column(Column::make('name')->headerGroup('Record information'))
            ->column(Column::make('id')->label('ID')->headerGroup('Record information'))
            ->paginate(100)
            ->readOnly()
            ->build();
    }
}

final class VirtualizedRowsFixedColumnsTable implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Fixed records')
            ->model(VirtualizedRowsDataModel::class)
            ->permissions(read: 'records.read', create: 'records.create', modify: 'records.modify', remove: 'records.remove')
            ->hideId()
            ->column(Column::make('name')->fixed('start'))
            ->column(Column::make('id')->label('ID')->fixed('end'))
            ->paginate(100)
            ->readOnly()
            ->build();
    }
}

final class VirtualizedRowsHierarchicalTable implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Hierarchical records')
            ->model(VirtualizedRowsDataModel::class)
            ->permissions(read: 'records.read', create: 'records.create', modify: 'records.modify', remove: 'records.remove')
            ->hideId()
            ->column(Column::make('name'))
            ->hierarchicalRows()
            ->paginate(100)
            ->readOnly()
            ->build();
    }
}

final class VirtualizedRowsPagedHierarchyTable implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Paged hierarchical records')
            ->model(VirtualizedRowsDataModel::class)
            ->permissions(read: 'records.read', create: 'records.create', modify: 'records.modify', remove: 'records.remove')
            ->hideId()
            ->column(Column::make('name'))
            ->hierarchicalRows()
            ->paginate(10)
            ->readOnly()
            ->build();
    }
}

final class VirtualizedRowsMergedTable implements ProvidesTableDefinition
{
    public static function builder(): TableBuilder
    {
        return TableBuilder::make()
            ->title('Merged records')
            ->model(VirtualizedRowsDataModel::class)
            ->permissions(read: 'records.read', create: 'records.create', modify: 'records.modify', remove: 'records.remove')
            ->hideId()
            ->column(Column::make('parent_id')->label('Parent')->mergeAdjacent())
            ->paginate(100);
    }

    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->readOnly()->build();
    }
}

final class VirtualizedRowsRecord extends Model
{
    protected $table = 'arch_virtual_rows';

    protected $guarded = [];
}

final class VirtualizedRowsDataModel extends AbstractEloquentDataModel
{
    public function modelClass(): string
    {
        return VirtualizedRowsRecord::class;
    }
}
