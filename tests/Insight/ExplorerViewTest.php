<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Insight;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Insight\Explorer\ExplorerBuilder;
use Entelechy\Architect\Insight\Explorer\ExplorerState;
use Entelechy\Architect\Insight\Livewire\ExplorerView;
use Entelechy\Architect\Tests\Fixtures\Insight\ExplorerOrder;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

class ExplorerViewTest extends ExplorerTestCase
{
    public static bool $allowed = true;

    /** @return Testable */
    protected function explorerView(?ExplorerBuilder $builder = null, array $query = [])
    {
        return Livewire::withQueryParams($query)->test(ExplorerView::class, ['payload' => ($builder ?? $this->explorer())->toPayload()]);
    }

    /** Only the node 'reports.explore' is granted; everything else is refused. */
    private function grantOnlyReports(): void
    {
        $this->app->bind(PermissionResolver::class, fn () => new class implements PermissionResolver
        {
            public function can(?Authenticatable $user, string $node): bool
            {
                return $node === 'reports.explore';
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return false;
            }
        });
    }

    public function test_it_draws_the_rows_and_the_controls(): void
    {
        $this->explorerView()
            ->assertSee('Explorer Order explorer')
            ->assertSee('Showing 1–6 of 6 rows')
            ->assertSee('paid')
            ->assertSee('Ann')
            ->assertSee('Download CSV')
            ->assertSee('Filters')
            ->assertSee('Columns')
            ->assertDontSee('do not leak')
            ->assertDontSee('secret-a');
    }

    public function test_a_user_without_the_permission_gets_no_data_and_no_actions(): void
    {
        $this->grantOnlyReports();
        $builder = $this->explorer()->permission('orders.secret');

        $this->explorerView($builder)->assertSee('You do not have access to this explorer.')->assertDontSee('paid')->assertDontSee('Ann');

        foreach ([
            fn ($component) => $component->call('setMode', 'summary'),
            fn ($component) => $component->call('sortBy', 'status'),
            fn ($component) => $component->call('export'),
            fn ($component) => $component->call('goToPage', 2),
            fn ($component) => $component->call('resetQuery'),
            fn ($component) => $component->call('addFilter'),
            fn ($component) => $component->set('state.columns', ['id']),
        ] as $attempt) {
            $attempt($this->explorerView($builder))->assertForbidden();
        }
    }

    public function test_a_user_with_the_permission_can_use_it(): void
    {
        $this->grantOnlyReports();

        $this->explorerView($this->explorer()->permission('reports.explore'))
            ->assertSee('Showing 1–6 of 6 rows')
            ->call('sortBy', 'total')
            ->assertSee('Showing 1–6 of 6 rows')
            ->assertOk();
    }

    public function test_the_permission_is_checked_again_on_every_request(): void
    {
        self::$allowed = true;
        $this->app->bind(PermissionResolver::class, fn () => new class implements PermissionResolver
        {
            public function can(?Authenticatable $user, string $node): bool
            {
                return ExplorerViewTest::$allowed;
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return false;
            }
        });

        $component = $this->explorerView($this->explorer()->permission('x'))->assertSee('Showing 1–6 of 6 rows');

        self::$allowed = false;

        $component->call('sortBy', 'status')->assertForbidden();
    }

    public function test_the_definition_cannot_be_swapped_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->explorerView()->set('payload', $this->explorer()->maxRows(50000)->toPayload());
    }

    public function test_a_tampered_state_is_cleaned_before_anything_is_queried(): void
    {
        $component = $this->explorerView()
            ->set('state.columns', ['id', 'internal_note', 'api_token'])
            ->set('state.filters', [['column' => 'internal_note', 'op' => 'eq', 'value' => 'do not leak']])
            ->set('state.sort', ['by' => '1; drop table explorer_orders', 'dir' => 'asc'])
            ->assertSee('Showing 1–6 of 6 rows')
            ->assertDontSee('do not leak');

        $this->assertSame(['id'], $component->get('state')['columns']);
        $this->assertSame([], $component->get('state')['filters']);
    }

    public function test_a_row_cannot_leak_through_a_forged_cell_or_html(): void
    {
        ExplorerOrder::create(['status' => '<script>alert(1)</script>', 'total' => 1]);

        $html = $this->explorerView()->html();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_columns_can_be_toggled_but_never_emptied(): void
    {
        $this->explorerView()
            ->set('state.columns', ['id', 'status'])
            ->assertSee('pending')
            ->assertDontSee('Ann')
            ->set('state.columns', [])
            ->assertSee('Ann');
    }

    public function test_sorting_cycles_ascending_descending_default(): void
    {
        $component = $this->explorerView()->call('sortBy', 'total');
        $this->assertSame(['by' => 'total', 'dir' => 'asc'], $component->get('state')['sort']);

        $component->call('sortBy', 'total');
        $this->assertSame(['by' => 'total', 'dir' => 'desc'], $component->get('state')['sort']);

        $component->call('sortBy', 'total');
        $this->assertNull($component->get('state')['sort']);

        $component->call('sortBy', 'customer.name');
        $this->assertNull($component->get('state')['sort'], 'a related column cannot be sorted by');
    }

    public function test_adding_and_removing_a_filter(): void
    {
        $component = $this->explorerView()
            ->set('draftColumn', 'status')
            ->assertSet('draftOp', 'contains')
            ->set('draftOp', 'eq')
            ->set('draftValue', 'pending')
            ->call('addFilter')
            ->assertSee('Showing 1–2 of 2 rows')
            ->assertSee('Status is pending')
            ->assertSet('draftColumn', '')
            ->assertSet('draftValue', '');

        $this->assertCount(1, $component->get('state')['filters']);

        $component->call('removeFilter', 0)->assertSee('Showing 1–6 of 6 rows');
    }

    public function test_a_bad_filter_value_is_explained_and_not_added(): void
    {
        $this->explorerView()
            ->set('draftColumn', 'total')
            ->set('draftOp', 'gt')
            ->set('draftValue', 'lots')
            ->call('addFilter')
            ->assertSee('Enter a number.')
            ->assertSee('Showing 1–6 of 6 rows')
            ->set('draftValue', '100')
            ->call('addFilter')
            ->assertSee('Showing 1–2 of 2 rows')
            ->assertDontSee('Enter a number.');
    }

    public function test_a_filter_with_no_column_or_operator_is_explained(): void
    {
        $this->explorerView()->call('addFilter')->assertSee('Pick a column to filter.');
        $this->explorerView()->set('draftColumn', 'nope')->assertSet('draftColumn', '');
        $this->explorerView()->set('draftColumn', 'status')->set('draftOp', 'regexp')->call('addFilter')->assertSee('Pick how to compare');
    }

    public function test_changing_the_column_resets_the_draft(): void
    {
        $this->explorerView()
            ->set('draftColumn', 'total')
            ->assertSet('draftOp', 'eq')
            ->set('draftValue', '5')
            ->set('draftColumn', 'paid')
            ->assertSet('draftOp', 'true')
            ->assertSet('draftValue', '');
    }

    public function test_filters_are_capped(): void
    {
        $component = $this->explorerView();

        for ($i = 0; $i < ExplorerState::MAX_FILTERS + 2; $i++) {
            $component->set('draftColumn', 'status')->set('draftOp', 'eq')->set('draftValue', 'paid')->call('addFilter');
        }

        $this->assertCount(ExplorerState::MAX_FILTERS, $component->get('state')['filters']);
        $component->assertSee('At most '.ExplorerState::MAX_FILTERS.' filters.');
    }

    public function test_paging(): void
    {
        $this->explorerView($this->explorer()->perPage(4))
            ->assertSee('Showing 1–4 of 6 rows')
            ->assertSee('Page 1 of 2')
            ->call('goToPage', 2)
            ->assertSee('Showing 5–6 of 6 rows')
            ->call('goToPage', 99)
            ->assertSee('Page 2 of 2')
            ->call('goToPage', -3)
            ->assertSee('Page 1 of 2');
    }

    public function test_changing_the_query_returns_to_the_first_page(): void
    {
        $this->explorerView($this->explorer()->perPage(4))
            ->call('goToPage', 2)
            ->call('sortBy', 'total')
            ->assertSee('Page 1 of 2')
            ->call('goToPage', 2)
            ->set('state.columns', ['id', 'status'])
            ->assertSee('Page 1 of 2');
    }

    public function test_the_truncation_notice_appears(): void
    {
        $this->explorerView($this->explorer()->maxRows(4))->assertSee('Showing 1–4 of 4 rows')->assertSee('Only the first 4 are reachable');
    }

    public function test_summary_mode(): void
    {
        $component = $this->explorerView()
            ->call('setMode', 'summary')
            ->assertSee('Summary')
            ->assertSee('Count')
            ->assertSee('Totals')
            ->set('state.group.by', 'status')
            ->assertSee('3 groups')
            ->assertSee('pending')
            ->assertSee('All');

        $this->assertSame('summary', $component->get('state')['mode']);

        $component->set('draftFunction', 'sum')->set('draftMeasureColumn', 'total')->call('addMeasure')->assertSee('Sum of Total')->assertSee('895.5');
        $this->assertCount(2, $component->get('state')['measures']);

        $component->call('removeMeasure', 0);
        $this->assertSame([['fn' => 'sum', 'column' => 'total']], $component->get('state')['measures']);
    }

    public function test_a_measure_that_does_not_fit_is_explained(): void
    {
        $this->explorerView()
            ->call('setMode', 'summary')
            ->set('draftFunction', 'sum')
            ->set('draftMeasureColumn', 'status')
            ->call('addMeasure')
            ->assertSee('Pick a summary and, for sums and averages, a number column.');
    }

    public function test_the_group_bucket_appears_for_dates(): void
    {
        $this->explorerView()
            ->call('setMode', 'summary')
            ->set('state.group.by', 'placed_on')
            ->assertSee('Per')
            ->assertSee('2026-01')
            ->set('state.group.bucket', 'year')
            ->assertSee('2026')
            ->assertDontSee('2026-01');
    }

    public function test_no_summary_tab_without_aggregates(): void
    {
        $this->explorerView($this->explorer()->allowAggregates([]))->assertDontSee('Summary')->call('setMode', 'summary')->assertSet('state.mode', 'rows');
    }

    public function test_reset_returns_to_the_defaults(): void
    {
        $this->explorerView()
            ->call('sortBy', 'total')
            ->set('draftColumn', 'status')->set('draftOp', 'eq')->set('draftValue', 'paid')->call('addFilter')
            ->call('resetQuery')
            ->assertSee('Showing 1–6 of 6 rows')
            ->assertSet('share', '');
    }

    public function test_the_export_downloads_a_csv(): void
    {
        $this->explorerView()->call('export')->assertFileDownloaded();
    }

    public function test_an_explorer_without_downloads_refuses_the_export_even_if_asked(): void
    {
        $component = $this->explorerView($this->explorer()->exportable(false))->assertDontSee('Download CSV');
        $component->call('export')->assertForbidden();
    }

    // ── The shared URL ──────────────────────────────────────────────────────

    public function test_the_query_is_kept_in_the_url_and_restored_from_it(): void
    {
        $component = $this->explorerView()
            ->set('draftColumn', 'status')->set('draftOp', 'eq')->set('draftValue', 'pending')->call('addFilter')
            ->call('sortBy', 'total');

        $share = $component->get('share');
        $this->assertNotSame('', $share);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $share);

        $restored = $this->explorerView(null, ['explore' => $share])
            ->assertSee('Showing 1–2 of 2 rows')
            ->assertSee('Status is pending');

        $this->assertSame($component->get('state'), $restored->get('state'));
    }

    public function test_a_default_query_leaves_the_url_clean(): void
    {
        $this->explorerView()->assertSet('share', '');
    }

    public function test_a_shared_link_is_validated_like_any_other_input(): void
    {
        $evil = rtrim(strtr(base64_encode(json_encode([
            'v' => 1,
            'n' => 'explorer',
            's' => [
                'columns' => ['id', 'internal_note'],
                'filters' => [['column' => 'internal_note', 'op' => 'eq', 'value' => 'do not leak'], ['column' => 'status', 'op' => 'eq', 'value' => 'paid']],
                'sort' => ['by' => 'x; drop table explorer_orders', 'dir' => 'desc'],
                'page' => 9999,
            ],
        ])), '+/', '-_'), '=');

        $component = $this->explorerView(null, ['explore' => $evil])->assertSee('Showing 1–3 of 3 rows')->assertDontSee('do not leak');

        $this->assertSame(['id'], $component->get('state')['columns']);
        $this->assertCount(1, $component->get('state')['filters']);
    }

    public function test_garbage_in_the_url_is_ignored(): void
    {
        foreach (['!!!', 'e30', str_repeat('A', 5000), rtrim(strtr(base64_encode('[]'), '+/', '-_'), '='), rtrim(strtr(base64_encode(json_encode(['v' => 2, 'n' => 'explorer', 's' => []])), '+/', '-_'), '=')] as $garbage) {
            $this->explorerView(null, ['explore' => $garbage])->assertSee('Showing 1–6 of 6 rows');
        }
    }

    public function test_a_link_made_for_another_explorer_is_not_applied(): void
    {
        $other = $this->explorerView($this->explorer()->name('other'))->set('draftColumn', 'status')->set('draftOp', 'eq')->set('draftValue', 'paid')->call('addFilter')->get('share');

        $this->explorerView(null, ['explore' => $other])->assertSee('Showing 1–6 of 6 rows');
        $this->explorerView($this->explorer()->name('other'), ['explore' => $other])->assertSee('Showing 1–3 of 3 rows');
    }

    public function test_a_user_without_permission_is_not_given_the_shared_state(): void
    {
        $this->grantOnlyReports();
        $share = $this->explorerView($this->explorer()->permission('reports.explore'))->call('sortBy', 'total')->get('share');

        $this->explorerView($this->explorer()->permission('no.way'), ['explore' => $share])->assertSee('You do not have access')->assertDontSee('paid');
    }

    public function test_a_scope_holds_even_for_a_shared_link(): void
    {
        $builder = $this->explorer()->scoped(fn (Builder $query) => $query->where('status', 'paid'));
        $share = rtrim(strtr(base64_encode(json_encode(['v' => 1, 'n' => 'explorer', 's' => ['filters' => [['column' => 'status', 'op' => 'neq', 'value' => 'paid']]]])), '+/', '-_'), '=');

        $this->explorerView($builder, ['explore' => $share])->assertSee('No rows match.');
    }
}
