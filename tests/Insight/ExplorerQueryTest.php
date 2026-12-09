<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Insight;

use Entelechy\Architect\Insight\Explorer\ExplorerCsv;
use Entelechy\Architect\Insight\Explorer\ExplorerQuery;
use Entelechy\Architect\Insight\Explorer\ExplorerState;
use Entelechy\Architect\Tests\Fixtures\Insight\ExplorerOrder;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ExplorerQueryTest extends ExplorerTestCase
{
    // ── State: nothing outside the lists survives ───────────────────────────

    public function test_unknown_and_unlisted_keys_are_dropped_from_the_state(): void
    {
        $state = ExplorerState::normalise([
            'columns' => ['id', 'internal_note', 'password', 'status; drop table x', 'nope', 'total'],
            'filters' => [
                ['column' => 'internal_note', 'op' => 'eq', 'value' => 'x'],
                ['column' => 'meta', 'op' => 'eq', 'value' => 'x'],
                ['column' => 'status', 'op' => 'eq', 'value' => 'paid'],
                ['column' => 'status', 'op' => 'regexp', 'value' => 'paid'],
                ['column' => 'total', 'op' => 'contains', 'value' => '1'],
                'not even an array',
            ],
            'group' => ['by' => 'internal_note', 'bucket' => 'day'],
            'measures' => [
                ['fn' => 'sum', 'column' => 'internal_note'],
                ['fn' => 'sum', 'column' => 'status'],
                ['fn' => 'drop', 'column' => 'total'],
                ['fn' => 'sum', 'column' => 'total'],
            ],
            'sort' => ['by' => 'internal_note', 'dir' => 'asc'],
            'mode' => ExplorerState::MODE_SUMMARY,
        ], $this->explorer());

        $this->assertSame(['id', 'total'], $state['columns']);
        $this->assertSame([['column' => 'status', 'op' => 'eq', 'value' => 'paid', 'value2' => null]], $state['filters']);
        $this->assertSame(['by' => '', 'bucket' => ''], $state['group']);
        $this->assertSame([['fn' => 'sum', 'column' => 'total']], $state['measures']);
        $this->assertNull($state['sort']);
    }

    public function test_the_summary_mode_needs_an_allowed_aggregate(): void
    {
        $builder = $this->explorer()->allowAggregates([]);

        $this->assertSame(ExplorerState::MODE_ROWS, ExplorerState::normalise(['mode' => 'summary'], $builder)['mode']);
        $this->assertSame(ExplorerState::MODE_ROWS, ExplorerState::normalise(['mode' => 'nonsense'], $this->explorer())['mode']);
    }

    public function test_measures_must_be_allowed_and_suit_the_column(): void
    {
        $builder = $this->explorer()->allowAggregates(['count', 'sum']);

        $state = ExplorerState::normalise(['mode' => 'summary', 'measures' => [
            ['fn' => 'avg', 'column' => 'total'],
            ['fn' => 'min', 'column' => 'total'],
            ['fn' => 'sum', 'column' => 'placed_on'],
            ['fn' => 'sum', 'column' => 'customer.name'],
            ['fn' => 'count', 'column' => 'whatever; drop'],
        ]], $builder);

        $this->assertSame([['fn' => 'count', 'column' => '']], $state['measures']);
    }

    public function test_an_empty_summary_gets_a_count_when_count_is_allowed(): void
    {
        $this->assertSame([['fn' => 'count', 'column' => '']], ExplorerState::normalise(['mode' => 'summary'], $this->explorer())['measures']);
        $this->assertSame([], ExplorerState::normalise(['mode' => 'summary'], $this->explorer()->allowAggregates(['sum']))['measures']);
    }

    public function test_values_are_coerced_to_their_column_type(): void
    {
        $filters = fn (array $filter) => ExplorerState::normalise(['filters' => [$filter]], $this->explorer())['filters'];

        $this->assertSame(10, $filters(['column' => 'quantity', 'op' => 'gt', 'value' => ' 10 '])[0]['value']);
        $this->assertSame(1.5, $filters(['column' => 'total', 'op' => 'gt', 'value' => '1.5'])[0]['value']);
        $this->assertSame([], $filters(['column' => 'total', 'op' => 'gt', 'value' => '1; drop table x']));
        $this->assertSame([], $filters(['column' => 'total', 'op' => 'gt', 'value' => '1e999']));
        $this->assertSame([], $filters(['column' => 'total', 'op' => 'gt', 'value' => '0x1A']));
        $this->assertSame([], $filters(['column' => 'total', 'op' => 'gt', 'value' => '']));
        $this->assertSame([], $filters(['column' => 'total', 'op' => 'gt', 'value' => ['1']]));
        $this->assertSame('2026-02-03', $filters(['column' => 'placed_on', 'op' => 'on', 'value' => '2026-02-03'])[0]['value']);
        $this->assertSame([], $filters(['column' => 'placed_on', 'op' => 'on', 'value' => '2026-02-30']));
        $this->assertSame([], $filters(['column' => 'placed_on', 'op' => 'on', 'value' => '2026-2-3']));
        $this->assertSame([], $filters(['column' => 'placed_on', 'op' => 'on', 'value' => "2026-02-03'; --"]));
        $this->assertSame([], $filters(['column' => 'status', 'op' => 'eq', 'value' => str_repeat('a', 256)]));
        $this->assertSame([], $filters(['column' => 'status', 'op' => 'eq', 'value' => "a\0b"]));
        $this->assertSame([], $filters(['column' => 'status', 'op' => 'eq', 'value' => "\xB1\x31"]));
        $this->assertSame([], $filters(['column' => 'status', 'op' => 'between', 'value' => 'a']));
        $this->assertSame([['column' => 'paid', 'op' => 'true', 'value' => null, 'value2' => null]], $filters(['column' => 'paid', 'op' => 'true', 'value' => 'ignored']));
    }

    public function test_the_number_of_filters_and_measures_is_capped(): void
    {
        $many = array_fill(0, 40, ['column' => 'status', 'op' => 'eq', 'value' => 'paid']);

        $this->assertCount(ExplorerState::MAX_FILTERS, ExplorerState::normalise(['filters' => $many], $this->explorer())['filters']);
    }

    public function test_the_page_is_clamped_and_garbage_is_ignored(): void
    {
        $this->assertSame(1, ExplorerState::normalise(['page' => -5], $this->explorer())['page']);
        $this->assertSame(1, ExplorerState::normalise(['page' => 'abc'], $this->explorer())['page']);
        $this->assertSame(100000, ExplorerState::normalise(['page' => 99999999], $this->explorer())['page']);
        $this->assertSame(ExplorerState::defaults($this->explorer()), ExplorerState::normalise(['columns' => 'x', 'filters' => 'x', 'group' => 'x', 'measures' => 'x', 'sort' => 'x'], $this->explorer()));
    }

    public function test_a_query_normalises_its_state_again(): void
    {
        $result = $this->explore(['columns' => ['internal_note', 'id'], 'sort' => ['by' => '1; drop table explorer_orders', 'dir' => 'asc']]);

        $this->assertSame(['id'], array_column($result->headers, 'key'));
        $this->assertSame(6, ExplorerOrder::count());
    }

    // ── Rows ────────────────────────────────────────────────────────────────

    public function test_rows_show_the_chosen_columns_in_a_stable_order(): void
    {
        $result = $this->explore(['columns' => ['status', 'id']]);

        $this->assertSame(['id', 'status'], array_column($result->headers, 'key'), 'columns keep the developer order');
        $this->assertSame(6, $result->total);
        $this->assertFalse($result->truncated);
        $this->assertSame(['1', '2', '3', '4', '5', '6'], $this->column($result, 'id'));
    }

    public function test_cells_are_formatted_as_text(): void
    {
        $result = $this->explore(['columns' => ['id', 'total', 'paid', 'placed_on', 'shipped_at', 'meta', 'headline', 'customer.name', 'customer.company.name']]);

        $first = array_combine(array_column($result->headers, 'key'), $result->rows[0]);
        $this->assertSame('100.00', $first['total']);
        $this->assertSame('Yes', $first['paid']);
        $this->assertSame('2026-01-05', $first['placed_on']);
        $this->assertSame('2026-01-05 09:30', $first['shipped_at']);
        $this->assertSame('{"a":1}', $first['meta']);
        $this->assertSame('PAID #1', $first['headline']);
        $this->assertSame('Ann', $first['customer.name']);
        $this->assertSame('Acme', $first['customer.company.name']);

        $third = array_combine(array_column($result->headers, 'key'), $result->rows[2]);
        $this->assertSame('No', $third['paid']);
        $this->assertSame('', $third['shipped_at']);
        $this->assertSame('Bob', $third['customer.name']);

        $sixth = array_combine(array_column($result->headers, 'key'), $result->rows[5]);
        $this->assertSame('', $sixth['customer.name'], 'a missing relation is an empty cell');
        $this->assertSame('', $sixth['customer.company.name']);
    }

    public function test_hidden_attributes_never_appear_in_a_row(): void
    {
        $result = $this->explore(['columns' => array_keys($this->explorer()->getColumns())]);

        $this->assertStringNotContainsString('do not leak', json_encode($result->rows));
        $this->assertStringNotContainsString('secret-', json_encode($result->rows));
    }

    public function test_relations_are_eager_loaded_not_queried_per_row(): void
    {
        DB::enableQueryLog();
        $this->explore(['columns' => ['id', 'customer.name', 'customer.company.name']]);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(5, $queries, "ran {$queries} queries for 6 rows");
    }

    public function test_sorting_orders_by_the_column_with_a_stable_tiebreak(): void
    {
        $by = fn (string $dir) => $this->column($this->explore(['columns' => ['id', 'status'], 'sort' => ['by' => 'status', 'dir' => $dir]]), 'id');

        $this->assertSame(['1', '2', '6', '3', '5', '4'], $by('asc'));
        $this->assertSame(['4', '3', '5', '1', '2', '6'], $by('desc'));
    }

    public function test_related_and_accessor_columns_cannot_be_sorted_by(): void
    {
        $result = $this->explore(['columns' => ['id', 'customer.name', 'headline'], 'sort' => ['by' => 'customer.name', 'dir' => 'desc']]);

        $this->assertSame(['1', '2', '3', '4', '5', '6'], $this->column($result, 'id'));
        $this->assertSame(['id', null, null], array_column($result->headers, 'sortKey'));
    }

    public function test_the_default_sort_applies_until_the_user_chooses(): void
    {
        $builder = $this->explorer()->defaultSort('total', 'desc');

        $this->assertSame(['6', '2', '1', '3', '5', '4'], $this->column($this->explore(['columns' => ['id']], $builder), 'id'));
        $this->assertSame(['4', '5', '3', '1', '2', '6'], $this->column($this->explore(['columns' => ['id'], 'sort' => ['by' => 'total', 'dir' => 'asc']], $builder), 'id'));
    }

    public function test_pages_do_not_overlap_and_the_last_one_is_partial(): void
    {
        $builder = $this->explorer()->perPage(4);

        $one = $this->explore(['columns' => ['id'], 'page' => 1], $builder);
        $two = $this->explore(['columns' => ['id'], 'page' => 2], $builder);
        $beyond = $this->explore(['columns' => ['id'], 'page' => 50], $builder);

        $this->assertSame(['1', '2', '3', '4'], $this->column($one, 'id'));
        $this->assertSame(['5', '6'], $this->column($two, 'id'));
        $this->assertSame(2, $one->pages);
        $this->assertSame([1, 4], [$one->from(), $one->to()]);
        $this->assertSame([5, 6], [$two->from(), $two->to()]);
        $this->assertSame(2, $beyond->page, 'a page past the end shows the last one');
    }

    public function test_max_rows_caps_what_can_be_reached_and_says_so(): void
    {
        $builder = $this->explorer()->maxRows(4)->perPage(3);

        $one = $this->explore(['columns' => ['id'], 'page' => 1], $builder);
        $two = $this->explore(['columns' => ['id'], 'page' => 2], $builder);

        $this->assertSame(4, $one->total);
        $this->assertTrue($one->truncated);
        $this->assertSame(['1', '2', '3'], $this->column($one, 'id'));
        $this->assertSame(['4'], $this->column($two, 'id'), 'the cap cuts the last page short');
        $this->assertSame(2, $two->pages);
        $this->assertSame(4, $this->explore(['columns' => ['id'], 'page' => 99], $builder)->to());
    }

    public function test_no_truncation_flag_when_the_result_fits(): void
    {
        $this->assertFalse($this->explore([], $this->explorer()->maxRows(6))->truncated);
        $this->assertTrue($this->explore([], $this->explorer()->maxRows(5))->truncated);
    }

    public function test_an_empty_result_is_empty_not_an_error(): void
    {
        $result = $this->explore(['filters' => [['column' => 'status', 'op' => 'eq', 'value' => 'nothing']]]);

        $this->assertSame(0, $result->total);
        $this->assertSame([], $result->rows);
        $this->assertSame([0, 0], [$result->from(), $result->to()]);
    }

    // ── Filters ─────────────────────────────────────────────────────────────

    public function test_text_filters(): void
    {
        $this->assertSame(['1', '2', '6'], $this->idsFor(['column' => 'status', 'op' => 'eq', 'value' => 'paid']));
        $this->assertSame(['3', '4', '5'], $this->idsFor(['column' => 'status', 'op' => 'neq', 'value' => 'paid']));
        $this->assertSame(['3', '5'], $this->idsFor(['column' => 'status', 'op' => 'contains', 'value' => 'end']));
        $this->assertSame(['3', '5'], $this->idsFor(['column' => 'status', 'op' => 'starts', 'value' => 'pen']));
        $this->assertSame([], $this->idsFor(['column' => 'status', 'op' => 'starts', 'value' => 'end']));
    }

    public function test_not_equal_includes_rows_without_a_value(): void
    {
        $this->assertSame(['2', '3', '4', '5', '6'], $this->idsFor(['column' => 'notes', 'op' => 'neq', 'value' => 'rush']));
    }

    public function test_empty_treats_null_and_blank_text_alike(): void
    {
        $this->assertSame(['2', '6'], $this->idsFor(['column' => 'notes', 'op' => 'empty']));
        $this->assertSame(['1', '3', '4', '5'], $this->idsFor(['column' => 'notes', 'op' => 'not_empty']));
    }

    public function test_like_wildcards_typed_by_the_user_match_themselves(): void
    {
        $this->assertSame(['5'], $this->idsFor(['column' => 'notes', 'op' => 'contains', 'value' => '%']));
        $this->assertSame(['5'], $this->idsFor(['column' => 'notes', 'op' => 'contains', 'value' => '_']));
        $this->assertSame(['5'], $this->idsFor(['column' => 'notes', 'op' => 'contains', 'value' => '0%_s']));
        $this->assertSame([], $this->idsFor(['column' => 'notes', 'op' => 'contains', 'value' => '!']));
        $this->assertSame([], $this->idsFor(['column' => 'notes', 'op' => 'starts', 'value' => '%']));
        $this->assertSame('!!!%!_', ExplorerQuery::escapeLike('!%_'));
    }

    public function test_sql_in_a_value_is_just_text(): void
    {
        foreach (["' OR '1'='1", "x' OR 1=1 --", "paid') UNION SELECT 1 --", '"; DROP TABLE explorer_orders; --'] as $attack) {
            foreach (['eq', 'contains', 'starts', 'neq'] as $op) {
                $ids = $this->idsFor(['column' => 'status', 'op' => $op, 'value' => $attack]);

                $this->assertSame($op === 'neq' ? ['1', '2', '3', '4', '5', '6'] : [], $ids, "{$op}: {$attack}");
            }
        }

        $this->assertSame(6, ExplorerOrder::count());
        $this->assertTrue(Schema::hasTable('explorer_orders'));
    }

    public function test_number_filters(): void
    {
        $this->assertSame(['2', '6'], $this->idsFor(['column' => 'total', 'op' => 'gt', 'value' => '100']));
        $this->assertSame(['1', '2', '6'], $this->idsFor(['column' => 'total', 'op' => 'gte', 'value' => '100']));
        $this->assertSame(['3', '4', '5'], $this->idsFor(['column' => 'total', 'op' => 'lt', 'value' => '100']));
        $this->assertSame(['1', '3', '4', '5'], $this->idsFor(['column' => 'total', 'op' => 'lte', 'value' => 100]));
        $this->assertSame(['1'], $this->idsFor(['column' => 'total', 'op' => 'eq', 'value' => '100']));
        $this->assertSame(['2', '3', '4', '5', '6'], $this->idsFor(['column' => 'total', 'op' => 'neq', 'value' => '100']));
        $this->assertSame(['1', '3'], $this->idsFor(['column' => 'total', 'op' => 'between', 'value' => '50', 'value2' => '100']));
        $this->assertSame(['1', '3'], $this->idsFor(['column' => 'total', 'op' => 'between', 'value' => '100', 'value2' => '50']), 'bounds given the wrong way round still work');
        $this->assertSame(['4'], $this->idsFor(['column' => 'total', 'op' => 'lt', 'value' => '0']));
    }

    public function test_boolean_filters(): void
    {
        $this->assertSame(['1', '2', '6'], $this->idsFor(['column' => 'paid', 'op' => 'true']));
        $this->assertSame(['3', '4', '5'], $this->idsFor(['column' => 'paid', 'op' => 'false']));
    }

    public function test_date_filters_compare_the_day(): void
    {
        $this->assertSame(['3'], $this->idsFor(['column' => 'placed_on', 'op' => 'on', 'value' => '2026-02-02']));
        $this->assertSame(['1', '2', '3'], $this->idsFor(['column' => 'placed_on', 'op' => 'before', 'value' => '2026-02-14']));
        $this->assertSame(['5', '6'], $this->idsFor(['column' => 'placed_on', 'op' => 'after', 'value' => '2026-02-14']));
        $this->assertSame(['3', '4'], $this->idsFor(['column' => 'placed_on', 'op' => 'between', 'value' => '2026-02-01', 'value2' => '2026-02-28']));
        $this->assertSame(['3', '4'], $this->idsFor(['column' => 'placed_on', 'op' => 'between', 'value' => '2026-02-28', 'value2' => '2026-02-01']));
    }

    public function test_datetime_filters_match_any_time_of_the_day(): void
    {
        $this->assertSame(['1'], $this->idsFor(['column' => 'shipped_at', 'op' => 'on', 'value' => '2026-01-05']));
        $this->assertSame(['1', '2', '6'], $this->idsFor(['column' => 'shipped_at', 'op' => 'not_empty']));
        $this->assertSame(['3', '4', '5'], $this->idsFor(['column' => 'shipped_at', 'op' => 'empty']));
    }

    public function test_filters_combine_with_and(): void
    {
        $result = $this->explore(['columns' => ['id'], 'filters' => [
            ['column' => 'status', 'op' => 'eq', 'value' => 'paid'],
            ['column' => 'total', 'op' => 'gt', 'value' => '200'],
            ['column' => 'quantity', 'op' => 'lt', 'value' => '4'],
        ]]);

        $this->assertSame(['2'], $this->column($result, 'id'));
    }

    public function test_filters_reach_through_relations(): void
    {
        $this->assertSame(['3', '4', '5'], $this->idsFor(['column' => 'customer.name', 'op' => 'neq', 'value' => 'Ann']), 'is-not on a relation leaves out rows that have no related record');
        $this->assertSame(['1', '2'], $this->idsFor(['column' => 'customer.name', 'op' => 'eq', 'value' => 'Ann']));
        $this->assertSame(['3', '4'], $this->idsFor(['column' => 'customer.name', 'op' => 'contains', 'value' => 'ob']));
        $this->assertSame(['1', '2'], $this->idsFor(['column' => 'customer.company.name', 'op' => 'eq', 'value' => 'Acme']));
        $this->assertSame(['3', '4'], $this->idsFor(['column' => 'customer.company.name', 'op' => 'starts', 'value' => 'Glo']));
    }

    public function test_an_empty_relation_filter_includes_rows_without_the_relation(): void
    {
        $this->assertSame(['5', '6'], $this->idsFor(['column' => 'customer.company.name', 'op' => 'empty']));
        $this->assertSame(['1', '2', '3', '4'], $this->idsFor(['column' => 'customer.company.name', 'op' => 'not_empty']));
        $this->assertSame(['6'], $this->idsFor(['column' => 'customer.name', 'op' => 'empty']));
    }

    public function test_a_filter_on_a_column_that_is_not_shown_still_works(): void
    {
        $builder = $this->explorer()->allowColumns(['id'])->allowFilters(['status']);

        $this->assertSame(['3', '5'], $this->column($this->explore(['filters' => [['column' => 'status', 'op' => 'eq', 'value' => 'pending']]], $builder), 'id'));
        $this->assertSame(6, $this->explore(['filters' => [['column' => 'total', 'op' => 'eq', 'value' => '100']]], $builder)->total, 'an unlisted filter is ignored, not applied');
    }

    // ── Scope and permission ────────────────────────────────────────────────

    public function test_a_scope_is_always_applied_and_cannot_be_filtered_away(): void
    {
        $builder = $this->explorer()->scoped(fn (Builder $query) => $query->where('status', 'paid'));

        $this->assertSame(['1', '2', '6'], $this->column($this->explore(['columns' => ['id']], $builder), 'id'));
        $this->assertSame(0, $this->explore(['columns' => ['id'], 'filters' => [['column' => 'status', 'op' => 'neq', 'value' => 'paid']]], $builder)->total);
        $this->assertSame([['3']], $this->explore($this->summaryState(['measures' => [['fn' => 'count']]]), $builder)->rows);
    }

    public function test_a_scope_receives_the_user_and_applies_to_the_count_and_the_summary(): void
    {
        $user = new class implements Authenticatable
        {
            public function getAuthIdentifierName(): string
            {
                return 'id';
            }

            public function getAuthIdentifier(): int
            {
                return 7;
            }

            public function getAuthPasswordName(): string
            {
                return 'password';
            }

            public function getAuthPassword(): string
            {
                return '';
            }

            public function getRememberToken(): string
            {
                return '';
            }

            public function setRememberToken($value): void {}

            public function getRememberTokenName(): string
            {
                return '';
            }
        };

        $builder = $this->explorer()->scoped(fn (Builder $query, ?Authenticatable $who) => $query->where('quantity', '>', $who?->getAuthIdentifier() === 7 ? 3 : 100));

        $result = (new ExplorerQuery($builder, ['columns' => ['id']], $user))->result();
        $this->assertSame(['5', '6'], $this->column($result, 'id'));
        $this->assertSame(2, $result->total);

        $anonymous = (new ExplorerQuery($builder, ['columns' => ['id']], null))->result();
        $this->assertSame(0, $anonymous->total);

        $summary = (new ExplorerQuery($builder, ['mode' => 'summary'], $user))->result();
        $this->assertSame([['2']], $summary->rows);
    }

    // ── Summary ─────────────────────────────────────────────────────────────

    public function test_a_summary_counts_and_totals_by_group(): void
    {
        $result = $this->explore($this->summaryState([
            'group' => ['by' => 'status'],
            'measures' => [['fn' => 'count'], ['fn' => 'sum', 'column' => 'total'], ['fn' => 'avg', 'column' => 'total'], ['fn' => 'min', 'column' => 'total'], ['fn' => 'max', 'column' => 'quantity']],
        ]));

        $this->assertSame(['Status', 'Count', 'Sum of Total', 'Average of Total', 'Lowest Total', 'Highest Quantity'], array_column($result->headers, 'label'));
        $this->assertSame([
            ['paid', '3', '850.5', '283.5', '100', '4'],
            ['pending', '2', '85', '42.5', '10', '5'],
            ['refunded', '1', '-40', '-40', '-40', '1'],
        ], $result->rows);
        $this->assertSame(['All', '6', '895.5', '149.25', '-40', '5'], $result->totals);
        $this->assertSame(3, $result->total);
    }

    public function test_a_summary_without_a_group_is_one_row_of_totals(): void
    {
        $result = $this->explore($this->summaryState(['measures' => [['fn' => 'count'], ['fn' => 'sum', 'column' => 'quantity']]]));

        $this->assertSame([['6', '16']], $result->rows);
        $this->assertNull($result->totals);
    }

    public function test_summary_numbers_follow_the_application_locale(): void
    {
        app()->setLocale('fr');
        ExplorerOrder::create(['status' => 'paid', 'total' => 12345.6, 'quantity' => 1]);

        $result = $this->explore($this->summaryState(['measures' => [['fn' => 'sum', 'column' => 'total']]]));

        $this->assertSame("13\u{202F}241,1", $result->rows[0][0]);
    }

    public function test_summary_numbers_use_the_fallback_locale_when_active_locale_is_not_icu_supported(): void
    {
        config(['app.fallback_locale' => 'fr']);
        app()->setLocale('docs-example');
        ExplorerOrder::create(['status' => 'paid', 'total' => 12345.6, 'quantity' => 1]);

        $result = $this->explore($this->summaryState(['measures' => [['fn' => 'sum', 'column' => 'total']]]));

        $this->assertSame("13\u{202F}241,1", $result->rows[0][0]);
    }

    public function test_a_summary_respects_filters(): void
    {
        $result = $this->explore($this->summaryState([
            'filters' => [['column' => 'customer.company.name', 'op' => 'eq', 'value' => 'Globex']],
            'group' => ['by' => 'status'],
            'measures' => [['fn' => 'count']],
        ]));

        $this->assertSame([['pending', '1'], ['refunded', '1']], $result->rows);
    }

    public function test_groups_can_be_ordered_by_a_measure(): void
    {
        $state = $this->summaryState(['group' => ['by' => 'status'], 'measures' => [['fn' => 'sum', 'column' => 'total']]]);

        $this->assertSame(['paid', 'pending', 'refunded'], array_column($this->explore($state + ['sort' => ['by' => 'm0', 'dir' => 'desc']])->rows, 0));
        $this->assertSame(['refunded', 'pending', 'paid'], array_column($this->explore($state + ['sort' => ['by' => 'm0', 'dir' => 'asc']])->rows, 0));
        $this->assertSame(['refunded', 'pending', 'paid'], array_column($this->explore($state + ['sort' => ['by' => 'group', 'dir' => 'desc']])->rows, 0));
        $this->assertSame(['paid', 'pending', 'refunded'], array_column($this->explore($state + ['sort' => ['by' => 'm9', 'dir' => 'desc']])->rows, 0), 'an unknown measure falls back to ordering by group');
    }

    public function test_boolean_groups_are_labelled_yes_and_no(): void
    {
        $result = $this->explore($this->summaryState(['group' => ['by' => 'paid'], 'measures' => [['fn' => 'count']]]));

        $this->assertSame([['No', '3'], ['Yes', '3']], $result->rows);
    }

    public function test_dates_group_by_day_month_or_year(): void
    {
        $by = fn (string $bucket) => $this->explore($this->summaryState(['group' => ['by' => 'placed_on', 'bucket' => $bucket], 'measures' => [['fn' => 'count']]]))->rows;

        $this->assertSame([['2026-01', '2'], ['2026-02', '2'], ['2026-03', '2']], $by('month'));
        $this->assertSame([['2026', '6']], $by('year'));
        $this->assertCount(6, $by('day'));
        $this->assertSame(['2026-01-05', '1'], $by('day')[0]);
        $this->assertSame([['2026-01', '2'], ['2026-02', '2'], ['2026-03', '2']], $by('week-of-the-moon'), 'an unknown bucket becomes month');
    }

    public function test_a_group_with_no_value_is_labelled(): void
    {
        $result = $this->explore($this->summaryState(['group' => ['by' => 'shipped_at', 'bucket' => 'year'], 'measures' => [['fn' => 'count']]]), $this->explorer()->allowGroups(['shipped_at']));

        $this->assertSame([['(empty)', '3'], ['2026', '3']], $result->rows);
    }

    public function test_groups_are_capped_by_max_rows(): void
    {
        $builder = $this->explorer()->maxRows(2);
        $result = $this->explore($this->summaryState(['group' => ['by' => 'placed_on', 'bucket' => 'day'], 'measures' => [['fn' => 'count']]]), $builder);

        $this->assertSame(2, $result->total);
        $this->assertTrue($result->truncated);
        $this->assertCount(2, $result->rows);
    }

    public function test_groups_are_paged(): void
    {
        $builder = $this->explorer()->perPage(4);
        $state = $this->summaryState(['group' => ['by' => 'placed_on', 'bucket' => 'day'], 'measures' => [['fn' => 'count']]]);

        $this->assertCount(4, $this->explore($state, $builder)->rows);
        $this->assertCount(2, $this->explore($state + ['page' => 2], $builder)->rows);
        $this->assertSame(2, $this->explore($state, $builder)->pages);
    }

    public function test_a_summary_without_measures_is_empty(): void
    {
        $result = $this->explore($this->summaryState(['group' => ['by' => 'status']]), $this->explorer()->allowAggregates(['sum']));

        $this->assertSame([], $result->rows);
        $this->assertSame(0, $result->total);
    }

    public function test_a_measure_that_is_not_allowed_is_not_computed(): void
    {
        $builder = $this->explorer()->allowAggregates(['count']);
        $result = $this->explore($this->summaryState(['measures' => [['fn' => 'sum', 'column' => 'total'], ['fn' => 'count']]]), $builder);

        $this->assertSame(['Count'], array_column($result->headers, 'label'));
        $this->assertSame([['6']], $result->rows);
    }

    // ── Export ──────────────────────────────────────────────────────────────

    /** @return list<list<string|null>> */
    private function csv(array $state, $builder = null): array
    {
        ob_start();
        ExplorerCsv::stream($builder ?? $this->explorer(), $state, null)->sendContent();
        $body = (string) ob_get_clean();

        return array_map(fn (string $line): array => str_getcsv($line, ',', '"', ''), array_filter(explode("\n", $body), fn (string $line): bool => $line !== ''));
    }

    public function test_the_export_has_a_header_and_every_row(): void
    {
        $rows = $this->csv(['columns' => ['id', 'status', 'customer.name']]);

        $this->assertSame(['Id', 'Status', 'Customer'], $rows[0]);
        $this->assertCount(7, $rows);
        $this->assertSame(['1', 'paid', 'Ann'], $rows[1]);
        $this->assertSame(['6', 'paid', ''], $rows[6]);
    }

    public function test_the_export_is_not_limited_to_one_page_but_to_max_rows(): void
    {
        $this->assertCount(7, $this->csv(['columns' => ['id']], $this->explorer()->perPage(2)));
        $this->assertCount(4, $this->csv(['columns' => ['id']], $this->explorer()->perPage(2)->maxRows(3)));
    }

    public function test_the_export_follows_the_filters_and_the_sort(): void
    {
        $rows = $this->csv(['columns' => ['id', 'total'], 'filters' => [['column' => 'status', 'op' => 'eq', 'value' => 'paid']], 'sort' => ['by' => 'total', 'dir' => 'desc']]);

        $this->assertSame([['Id', 'Total'], ['6', '500.00'], ['2', '250.50'], ['1', '100.00']], $rows);
    }

    public function test_formulas_in_cells_are_neutralised(): void
    {
        $rows = $this->csv(['columns' => ['id', 'notes'], 'filters' => [['column' => 'status', 'op' => 'eq', 'value' => 'refunded']]]);

        $this->assertSame("'=HYPERLINK(\"http://evil.example\",\"click\")", $rows[1][1]);
        $this->assertSame("'=x", ExplorerCsv::safeCell('=x'));
        $this->assertSame("'+1", ExplorerCsv::safeCell('+1'));
        $this->assertSame("'-1+1", ExplorerCsv::safeCell('-1+1'));
        $this->assertSame("'@SUM(A1)", ExplorerCsv::safeCell('@SUM(A1)'));
        $this->assertSame("'\tx", ExplorerCsv::safeCell("\tx"));
        $this->assertSame("'\rx", ExplorerCsv::safeCell("\rx"));
        $this->assertSame('plain', ExplorerCsv::safeCell('plain'));
        $this->assertSame('', ExplorerCsv::safeCell(''));
    }

    public function test_plain_numbers_stay_numbers(): void
    {
        $this->assertSame('-40', ExplorerCsv::safeCell('-40'));
        $this->assertSame('-40.50', ExplorerCsv::safeCell('-40.50'));
        $this->assertSame("'-40abc", ExplorerCsv::safeCell('-40abc'));

        $rows = $this->csv(['columns' => ['id', 'total'], 'filters' => [['column' => 'status', 'op' => 'eq', 'value' => 'refunded']]]);
        $this->assertSame('-40.00', $rows[1][1]);
    }

    public function test_headers_are_neutralised_too(): void
    {
        $builder = $this->explorer()->allowColumns(['id', 'status' => '=1+1']);

        $this->assertSame(["'=1+1"], array_slice($this->csv(['columns' => ['status']], $builder)[0], 0, 1));
    }

    public function test_the_export_leaves_hidden_attributes_out(): void
    {
        $body = json_encode($this->csv(['columns' => array_keys($this->explorer()->getColumns())]));

        $this->assertStringNotContainsString('do not leak', $body);
        $this->assertStringNotContainsString('secret-', $body);
    }

    public function test_a_summary_exports_as_a_summary(): void
    {
        $rows = $this->csv($this->summaryState(['group' => ['by' => 'status'], 'measures' => [['fn' => 'count']]]));

        $this->assertSame([['Status', 'Count'], ['paid', '3'], ['pending', '2'], ['refunded', '1']], $rows);
    }

    public function test_the_download_is_a_csv_attachment(): void
    {
        $response = ExplorerCsv::stream($this->explorer()->title('Open orders'), [], null);

        $this->assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression('/^attachment; filename="open-orders-\d{8}-\d{6}\.csv"$/', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
