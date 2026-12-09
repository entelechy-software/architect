<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Performance;

use Entelechy\Architect\Table\AbstractEloquentDataModel;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\QueryContext;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;

/** Kept outside the default suite so the 10k-row fixture does not raise suite peak memory. */
#[Group('performance-baseline')]
final class TableQueryBaselineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('architect_perf_records', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->index();
            $table->string('status')->index();
            $table->timestamps();
        });

        foreach (array_chunk(range(0, 9999), 500) as $chunk) {
            $now = now();
            DB::table('architect_perf_records')->insert(array_map(
                static fn (int $number): array => [
                    'name' => sprintf('Record %05d', $number),
                    'status' => $number % 2 === 0 ? 'active' : 'inactive',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                $chunk,
            ));
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('architect_perf_records');

        parent::tearDown();
    }

    public function test_filtered_table_query_and_render_stay_within_the_baseline_budget(): void
    {
        $context = new QueryContext(
            search: 'Record 000',
            sortColumn: 'name',
            perPage: 50,
            searchableColumns: ['name'],
        );
        $model = new PerformanceBaselineDataModel;
        $samples = [];

        for ($iteration = 0; $iteration < 30; $iteration++) {
            $startedAt = hrtime(true);
            $page = $model->forList($context);
            $elapsedMs = (hrtime(true) - $startedAt) / 1_000_000;

            self::assertCount(50, $page->items());
            self::assertSame(100, $page->total());

            if ($iteration >= 5) {
                $samples[] = $elapsedMs;
            }
        }

        sort($samples);
        $p95 = $samples[(int) ceil(count($samples) * 0.95) - 1];
        $renderStartedAt = hrtime(true);
        $component = Livewire::test(Engine::class, ['definitionClass' => PerformanceBaselineTableDefinition::class])
            ->set('search', 'Record 000')
            ->set('sortColumn', 'name');
        $renderMs = (hrtime(true) - $renderStartedAt) / 1_000_000;
        $html = $component->html();
        $renderedRows = preg_match_all('/<tr[^>]*wire:key="row-/', $html);
        $result = sprintf(
            'rows=10000 page_size=50 query_p95_ms=%.2f component_render_ms=%.2f rendered_rows=%d html_bytes=%d',
            $p95,
            $renderMs,
            $renderedRows,
            strlen($html),
        );

        fwrite(STDERR, "[performance-baseline] {$result}".PHP_EOL);

        self::assertLessThanOrEqual(100, $p95, $result);
        self::assertLessThanOrEqual(500, $renderMs, $result);
        self::assertSame(50, $renderedRows, $result);
        self::assertLessThanOrEqual(400_000, strlen($html), $result);
        self::assertStringContainsString('Record 00000', $html);
        self::assertStringNotContainsString('Record 09999', $html);
    }
}

final class PerformanceBaselineRecord extends Model
{
    protected $table = 'architect_perf_records';

    protected $guarded = [];
}

final class PerformanceBaselineDataModel extends AbstractEloquentDataModel
{
    public function modelClass(): string
    {
        return PerformanceBaselineRecord::class;
    }
}

final class PerformanceBaselineTableDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Performance Baseline')
            ->model(PerformanceBaselineDataModel::class)
            ->permissions('performance.read', 'performance.create', 'performance.modify', 'performance.remove')
            ->column(Column::make('name')->searchable()->sortable())
            ->column(Column::make('status'))
            ->paginate(50)
            ->build();
    }
}
