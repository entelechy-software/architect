<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Insight;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Insight\Explorer\ExplorerBuilder;
use Entelechy\Architect\Insight\Explorer\ExplorerQuery;
use Entelechy\Architect\Insight\Explorer\ExplorerResult;
use Entelechy\Architect\Insight\Explorer\ExplorerState;
use Entelechy\Architect\Tests\Fixtures\Insight\ExplorerCompany;
use Entelechy\Architect\Tests\Fixtures\Insight\ExplorerCustomer;
use Entelechy\Architect\Tests\Fixtures\Insight\ExplorerOrder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Schema;

abstract class ExplorerTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        app('translator')->addLines([
            'architect.explorer_filter_limit' => 'At most :count filters.',
            'architect.explorer_measure_required' => 'Pick a summary and, for sums and averages, a number column.',
            'architect.explorer_filter_column_required' => 'Pick a column to filter.',
            'architect.explorer_filter_operator' => 'Pick how to compare :column.',
            'architect.explorer_filter_value_required' => 'Enter a value.',
            'architect.explorer_filter_value_invalid' => 'That value is too long or not valid text.',
            'architect.explorer_filter_number_required' => 'Enter a number.',
            'architect.explorer_filter_date_format' => 'Enter a date as year-month-day.',
            'architect.explorer_total_all' => 'All',
            'architect.explorer_measure_count' => 'Count',
            'architect.explorer_measure_sum' => 'Sum of :column',
            'architect.explorer_measure_average' => 'Average of :column',
            'architect.explorer_measure_lowest' => 'Lowest :column',
            'architect.explorer_measure_highest' => 'Highest :column',
            'architect.explorer_value_empty' => '(empty)',
            'architect.explorer_value_yes' => 'Yes',
            'architect.explorer_value_no' => 'No',
        ], 'en', 'architect');

        Schema::create('explorer_companies', function ($table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('explorer_customers', function ($table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('api_token')->nullable();
        });

        Schema::create('explorer_orders', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('status');
            $table->decimal('total', 10, 2)->default(0);
            $table->integer('quantity')->default(1);
            $table->boolean('paid')->default(false);
            $table->date('placed_on')->nullable();
            $table->dateTime('shipped_at')->nullable();
            $table->string('notes')->nullable();
            $table->string('internal_note')->nullable();
            $table->json('meta')->nullable();
            $table->string('owner_type')->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
        });

        $acme = ExplorerCompany::create(['name' => 'Acme']);
        $globex = ExplorerCompany::create(['name' => 'Globex']);
        $ann = ExplorerCustomer::create(['name' => 'Ann', 'company_id' => $acme->id, 'api_token' => 'secret-a']);
        $bob = ExplorerCustomer::create(['name' => 'Bob', 'company_id' => $globex->id, 'api_token' => 'secret-b']);
        $cy = ExplorerCustomer::create(['name' => 'Cy', 'api_token' => 'secret-c']);

        $orders = [
            [$ann, 'paid', 100.00, 1, true, '2026-01-05', 'rush', ['a' => 1]],
            [$ann, 'paid', 250.50, 2, true, '2026-01-20', null, null],
            [$bob, 'pending', 75.00, 3, false, '2026-02-02', 'call first', null],
            [$bob, 'refunded', -40.00, 1, false, '2026-02-14', '=HYPERLINK("http://evil.example","click")', null],
            [$cy, 'pending', 10.00, 5, false, '2026-03-01', '100%_sure', null],
            [null, 'paid', 500.00, 4, true, '2026-03-15', '', null],
        ];

        foreach ($orders as [$customer, $status, $total, $quantity, $paid, $placed, $notes, $meta]) {
            ExplorerOrder::create([
                'customer_id' => $customer?->id,
                'status' => $status,
                'total' => $total,
                'quantity' => $quantity,
                'paid' => $paid,
                'placed_on' => $placed,
                'shipped_at' => $paid ? $placed.' 09:30:00' : null,
                'notes' => $notes,
                'internal_note' => 'do not leak',
                'meta' => $meta,
            ]);
        }
    }

    protected function explorer(): ExplorerBuilder
    {
        return Architect::explorer(ExplorerOrder::class)
            ->allowColumns([
                'id',
                'status',
                'total' => 'Total',
                'quantity',
                'paid',
                'placed_on' => 'Placed',
                'shipped_at',
                'notes',
                'meta',
                'headline',
                'customer.name' => 'Customer',
                'customer.company.name' => 'Company',
            ])
            ->allowFilters(['status', 'total', 'quantity', 'paid', 'placed_on', 'shipped_at', 'notes', 'customer.name', 'customer.company.name'])
            ->allowGroups(['status', 'paid', 'placed_on'])
            ->allowAggregates(['count', 'sum', 'avg', 'min', 'max'])
            ->perPage(10);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function explore(array $state = [], ?ExplorerBuilder $builder = null): ExplorerResult
    {
        $builder ??= $this->explorer();

        return (new ExplorerQuery($builder, $state, null))->result();
    }

    /** @return list<string> the cells of one column, in order */
    protected function column(ExplorerResult $result, string $key): array
    {
        $index = array_search($key, array_column($result->headers, 'key'), true);
        $this->assertNotFalse($index, "No column {$key} in the result");

        return array_column($result->rows, $index);
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return list<string> ids of the rows matching one filter
     */
    protected function idsFor(array $filter, ?ExplorerBuilder $builder = null): array
    {
        $result = $this->explore(['columns' => ['id'], 'filters' => [$filter]], $builder);

        return $this->column($result, 'id');
    }

    /** @return array<string, mixed> */
    protected function summaryState(array $extra = []): array
    {
        return $extra + ['mode' => ExplorerState::MODE_SUMMARY];
    }
}
