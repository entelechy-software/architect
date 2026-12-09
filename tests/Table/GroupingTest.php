<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Table\AbstractEloquentDataModel;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Grouping\RowGrouper;
use Entelechy\Architect\Table\Grouping\TableGrouping;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\QueryContext;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Livewire\Livewire;
use LogicException;

class GroupingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

        Schema::create('grp_orders', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('status')->nullable();
            $table->integer('total')->default(0);
            $table->timestamps();
        });
    }

    private function order(string $name, ?string $status, int $total = 0): void
    {
        GrpOrder::query()->create(['name' => $name, 'status' => $status, 'total' => $total]);
    }

    private function position(string $html, string $text): int
    {
        preg_match('/>\s*'.preg_quote($text, '/').'\s*</', $html, $match, PREG_OFFSET_CAPTURE);

        return $match[0][1] ?? PHP_INT_MAX;
    }

    // ── RowGrouper (no database) ─────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return [
            ['id' => 1, 'name' => 'A', 'status' => 'paid', 'total' => 10],
            ['id' => 2, 'name' => 'B', 'status' => 'open', 'total' => 5],
            ['id' => 3, 'name' => 'C', 'status' => 'paid', 'total' => 20],
            ['id' => 4, 'name' => 'D', 'status' => null, 'total' => 1],
        ];
    }

    public function test_rows_are_kept_together_by_group_in_order_of_first_appearance(): void
    {
        $result = RowGrouper::group($this->rows(), new TableGrouping('status'));

        $this->assertSame([1, 3, 2, 4], array_column($result['rows'], 'id'));
        $this->assertSame([0, 2, 3], array_keys($result['headers']));
        $this->assertSame(['paid', 'open', ''], array_column($result['headers'], 'key'));
        $this->assertSame([2, 1, 1], array_column($result['headers'], 'count'));
    }

    public function test_labels_come_from_options_then_the_key_and_no_value_has_its_own_label(): void
    {
        app('translator')->addLines(['architect.table_group_no_value' => 'No value'], 'en', 'architect');
        $result = RowGrouper::group($this->rows(), new TableGrouping('status'), ['paid' => 'Paid in full']);

        $this->assertSame(['Paid in full', 'open', 'No value'], array_column($result['headers'], 'label'));
    }

    public function test_a_label_closure_receives_the_key_and_the_rows(): void
    {
        $grouping = new TableGrouping('status', label: fn (string $key, Collection $rows) => strtoupper($key ?: 'none').' ('.$rows->sum('total').')');

        $this->assertSame(['PAID (30)', 'OPEN (5)', 'NONE (1)'], array_column(RowGrouper::group($this->rows(), $grouping)['headers'], 'label'));
    }

    public function test_the_summary_sees_the_groups_rows_and_key(): void
    {
        $grouping = new TableGrouping('status', summary: fn (Collection $rows, string $key) => $rows->sum('total'));

        $this->assertSame(['30', '5', '1'], array_column(RowGrouper::group($this->rows(), $grouping)['headers'], 'summary'));
    }

    public function test_summaries_are_escaped_unless_they_are_htmlable(): void
    {
        $plain = new TableGrouping('status', summary: fn () => '<b>x</b>');
        $html = new TableGrouping('status', summary: fn (): Htmlable => new HtmlString('<b>x</b>'));

        $this->assertSame('&lt;b&gt;x&lt;/b&gt;', RowGrouper::group($this->rows(), $plain)['headers'][0]['summary']);
        $this->assertSame('<b>x</b>', RowGrouper::group($this->rows(), $html)['headers'][0]['summary']);
    }

    public function test_an_empty_summary_is_not_shown(): void
    {
        $grouping = new TableGrouping('status', summary: fn () => null);

        $this->assertNull(RowGrouper::group($this->rows(), $grouping)['headers'][0]['summary']);
    }

    public function test_a_closure_can_compute_the_group(): void
    {
        $rows = [['d' => '2026-01-05'], ['d' => '2026-02-09'], ['d' => '2026-01-20']];

        $result = RowGrouper::group($rows, new TableGrouping(fn (array $row) => substr($row['d'], 0, 7)));

        $this->assertSame(['2026-01', '2026-02'], array_column($result['headers'], 'key'));
        $this->assertSame(['2026-01-05', '2026-01-20', '2026-02-09'], array_column($result['rows'], 'd'));
    }

    public function test_a_dot_path_groups_by_a_relationship_value(): void
    {
        $rows = [['customer' => ['name' => 'Ada']], ['customer' => ['name' => 'Bob']], ['customer' => ['name' => 'Ada']]];

        $result = RowGrouper::group($rows, new TableGrouping('customer.name'));

        $this->assertSame(['Ada', 'Bob'], array_column($result['headers'], 'key'));
        $this->assertSame([2, 1], array_column($result['headers'], 'count'));
    }

    public function test_awkward_values_become_stable_keys(): void
    {
        $rows = [['v' => true], ['v' => false], ['v' => 5], ['v' => 'x'], ['v' => ['a' => 1]], ['v' => new \DateTimeImmutable('2026-03-04')]];

        $keys = array_column(RowGrouper::group($rows, new TableGrouping('v'))['headers'], 'key');

        $this->assertSame(['1', '0', '5', 'x', '{"a":1}', '2026-03-04'], $keys);
    }

    public function test_numeric_looking_keys_do_not_collide(): void
    {
        $rows = [['v' => 1], ['v' => '1'], ['v' => '01']];

        $this->assertSame(['1', '01'], array_column(RowGrouper::group($rows, new TableGrouping('v'))['headers'], 'key'));
    }

    public function test_totals_are_attached_by_key(): void
    {
        $result = RowGrouper::group($this->rows(), new TableGrouping('status'), [], ['paid' => 12, 'open' => 9]);

        $this->assertSame([12, 9, null], array_column($result['headers'], 'total'));
    }

    public function test_no_rows_means_no_groups(): void
    {
        $this->assertSame(['rows' => [], 'headers' => []], RowGrouper::group([], new TableGrouping('status')));
    }

    public function test_only_a_plain_column_can_be_ordered_in_the_database(): void
    {
        $this->assertSame('status', (new TableGrouping('status'))->orderColumn());
        $this->assertNull((new TableGrouping('customer.name'))->orderColumn());
        $this->assertNull((new TableGrouping(fn () => 1))->orderColumn());
    }

    // ── builder ──────────────────────────────────────────────────────────

    private function builder(): TableBuilder
    {
        return TableBuilder::make()
            ->title('Orders')
            ->model(GrpOrderModel::class)
            ->permissions(read: 'o.read', create: 'o.create', modify: 'o.modify', remove: 'o.remove')
            ->column(Column::make('name')->label('Name')->type('text'))
            ->column(Column::make('status')->label('Status')->type('select')->options(['paid' => 'Paid', 'open' => 'Open']))
            ->column(Column::make('total')->label('Total')->type('number'))
            ->paginate(10);
    }

    public function test_group_by_a_column_summary_and_default_state(): void
    {
        $def = $this->builder()
            ->groupBy('status')
            ->groupSummary(fn (Collection $rows) => $rows->sum('total'))
            ->collapsedByDefault(false)
            ->build();

        $this->assertSame('status', $def->grouping->by);
        $this->assertNotNull($def->grouping->summary);
        $this->assertFalse($def->grouping->collapsedByDefault);
        $this->assertNull($this->builder()->build()->grouping);
    }

    public function test_the_order_of_the_grouping_calls_does_not_matter_for_the_options_already_set(): void
    {
        $def = $this->builder()->groupBy('status')->collapsedByDefault()->groupSummary(fn () => 1)->groupBy('status', fn () => 'x')->build();

        $this->assertTrue($def->grouping->collapsedByDefault);
        $this->assertNotNull($def->grouping->summary);
        $this->assertNotNull($def->grouping->label);
    }

    public function test_summary_and_collapsed_need_a_group_first(): void
    {
        foreach ([
            fn () => $this->builder()->groupSummary(fn () => 1),
            fn () => $this->builder()->collapsedByDefault(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected a LogicException.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_blank_group_is_rejected_and_an_unknown_column_fails_the_build(): void
    {
        try {
            $this->builder()->groupBy(' ');
            $this->fail('Expected an InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("groupBy('nope')");
        $this->builder()->groupBy('nope')->build();
    }

    public function test_a_closure_or_a_dot_path_need_not_be_a_column(): void
    {
        $this->assertNotNull($this->builder()->groupBy(fn (array $row) => $row['name'])->build()->grouping);
        $this->assertNotNull($this->builder()->groupBy('customer.name')->build()->grouping);
    }

    public function test_the_builder_stays_immutable(): void
    {
        $base = $this->builder();
        $base->groupBy('status');

        $this->assertNull($base->build()->grouping);
    }

    // ── data model ordering and totals ───────────────────────────────────

    public function test_the_model_orders_by_the_group_column_first_then_the_users_sort(): void
    {
        $this->order('Zed', 'open');
        $this->order('Amy', 'paid');
        $this->order('Bob', 'open');
        $this->order('Cat', 'paid');

        $context = new QueryContext(sortColumn: 'name', groupColumn: 'status');
        $names = array_column((new GrpOrderModel)->forList($context)->items(), 'name');

        $this->assertSame(['Bob', 'Zed', 'Amy', 'Cat'], $names);
    }

    public function test_a_group_column_that_is_not_in_the_table_is_ignored_not_an_sql_error(): void
    {
        $this->order('A', 'open');

        foreach (['customer', 'name; drop table grp_orders', 'status desc'] as $bad) {
            $items = (new GrpOrderModel)->forList(new QueryContext(groupColumn: $bad))->items();

            $this->assertCount(1, $items);
        }
    }

    public function test_totals_count_rows_per_value_under_the_current_search(): void
    {
        $this->order('A', 'paid');
        $this->order('B', 'paid');
        $this->order('C', 'open');
        $this->order('D', null);

        $model = new GrpOrderModel;

        $totals = $model->groupTotals(new QueryContext, 'status');
        ksort($totals);

        $this->assertSame(['' => 1, 'open' => 1, 'paid' => 2], $totals);
        $this->assertSame([], $model->groupTotals(new QueryContext, 'not_a_column'));
        $this->assertSame([], $model->groupTotals(new QueryContext, 'status; --'));
    }

    // ── the rendered table ───────────────────────────────────────────────

    public function test_a_grouped_table_renders_headers_counts_labels_summaries_and_groups_rows_together(): void
    {
        $this->order('A', 'paid', 10);
        $this->order('B', 'open', 5);
        $this->order('C', 'paid', 20);

        $html = Livewire::test(Engine::class, ['definitionClass' => GroupedOrdersTable::class])->html();

        $this->assertSame(2, substr_count($html, 'class="arch-group-row"'));
        $this->assertStringContainsString('Paid', $html);
        $this->assertStringContainsString('Total: 30', $html);
        $this->assertStringContainsString('Total: 5', $html);
        $this->assertStringContainsString('toggleGroup(', $html);
        $this->assertStringContainsString('groupingEnabled:         true', $html);
        $this->assertSame(3, substr_count($html, 'data-arch-group="'));
        $this->assertLessThan($this->position($html, 'A'), $this->position($html, 'B'), 'open sorts before paid');
        $this->assertLessThan($this->position($html, 'C'), $this->position($html, 'A'));
        $this->assertSame(1, preg_match('/Open<.*?>1<.*?Total: 5/s', $html));
    }

    public function test_group_headers_repeat_with_totals_when_a_group_spans_pages(): void
    {
        foreach (range(1, 12) as $i) {
            $this->order("O{$i}", 'paid');
        }
        $this->order('Other', 'open');

        $html = Livewire::test(Engine::class, ['definitionClass' => GroupedOrdersTable::class])->html();

        $this->assertStringContainsString('9 of 12', $html, 'open sorts first, so the page holds 9 of the 12 paid orders');
    }

    public function test_a_plain_table_renders_no_group_markup(): void
    {
        $this->order('A', 'paid');

        $html = Livewire::test(Engine::class, ['definitionClass' => PlainOrdersTable::class])->html();

        $this->assertStringNotContainsString('arch-group-row', $html);
        $this->assertStringNotContainsString('data-arch-group=', $html);
        $this->assertStringContainsString('groupingEnabled:         false', $html);
    }

    public function test_the_group_controls_show_only_when_there_are_groups(): void
    {
        $empty = Livewire::test(Engine::class, ['definitionClass' => GroupedOrdersTable::class])->html();
        $this->order('A', 'paid');
        $filled = Livewire::test(Engine::class, ['definitionClass' => GroupedOrdersTable::class])->html();

        $this->assertStringNotContainsString('setAllGroups(', $empty);
        $this->assertStringContainsString('setAllGroups(true)', $filled);
    }

    public function test_collapsed_by_default_reaches_the_browser(): void
    {
        $this->order('A', 'paid');

        $html = Livewire::test(Engine::class, ['definitionClass' => CollapsedOrdersTable::class])->html();

        $this->assertStringContainsString('groupsCollapsedByDefault: true', $html);
    }

    public function test_group_labels_and_keys_are_escaped(): void
    {
        $this->order('A', '<script>alert(1)</script>');
        $this->order('B', 'x" onmouseover="alert(2)');

        $html = Livewire::test(Engine::class, ['definitionClass' => GroupedOrdersTable::class])->html();

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('" onmouseover="', $html);
    }

    public function test_closure_groupings_group_the_page(): void
    {
        $this->order('Alpha', 'paid');
        $this->order('Beta', 'open');
        $this->order('Apex', 'open');

        $html = Livewire::test(Engine::class, ['definitionClass' => ClosureGroupedOrdersTable::class])->html();

        $this->assertSame(2, substr_count($html, 'class="arch-group-row"'));
        $this->assertLessThan($this->position($html, 'Beta'), $this->position($html, 'Apex'));
    }
}

final class GrpOrder extends Model
{
    protected $table = 'grp_orders';

    protected $guarded = [];
}

final class GrpOrderModel extends AbstractEloquentDataModel
{
    public function modelClass(): string
    {
        return GrpOrder::class;
    }
}

abstract class GroupedBase implements ProvidesTableDefinition
{
    protected static function base(): TableBuilder
    {
        return TableBuilder::make()
            ->title('Orders')
            ->model(GrpOrderModel::class)
            ->permissions(read: 'o.read', create: 'o.create', modify: 'o.modify', remove: 'o.remove')
            ->column(Column::make('name')->label('Name')->type('text'))
            ->column(Column::make('status')->label('Status')->type('select')->options(['paid' => 'Paid', 'open' => 'Open']))
            ->column(Column::make('total')->label('Total')->type('number'))
            ->paginate(10);
    }
}

final class GroupedOrdersTable extends GroupedBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::base()->groupBy('status')->groupSummary(fn (Collection $rows) => 'Total: '.$rows->sum('total'))->build();
    }
}

final class CollapsedOrdersTable extends GroupedBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::base()->groupBy('status')->collapsedByDefault()->build();
    }
}

final class PlainOrdersTable extends GroupedBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::base()->build();
    }
}

final class ClosureGroupedOrdersTable extends GroupedBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::base()->groupBy(fn (array $row) => substr((string) $row['name'], 0, 1))->build();
    }
}
