<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Stats;

use Entelechy\Architect\Stats\ArchitectStatDefinition;
use Entelechy\Architect\Stats\Contracts\ProvidesStatDefinition;
use Entelechy\Architect\Stats\Elements\MetricCard;
use Entelechy\Architect\Stats\Livewire\DashboardEngine;
use Entelechy\Architect\Stats\StatBuilder;
use Entelechy\Architect\Tests\TestCase;
use Maatwebsite\Excel\ExcelServiceProvider;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** A metrics section exports one row per card. It used to go through the table layout and come out empty. */
class DashboardMetricsExportTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), ExcelServiceProvider::class];
    }

    public function test_a_metrics_section_exports_a_row_per_card(): void
    {
        $engine = app(DashboardEngine::class);
        $engine->definitionClass = MetricsExportDashboardDefinition::class;

        $sheet = IOFactory::load($engine->export()->getFile()->getPathname())->getSheetByName('Totals');

        $this->assertNotNull($sheet);
        $this->assertSame([['Metric', 'Value'], ['Orders', 12], ['Revenue', 3400]], $sheet->toArray(null, true, false));
    }
}

final class MetricsExportDashboardDefinition implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        return StatBuilder::make()->type('dashboard')->title('Sales')->export()
            ->section(StatBuilder::make()->type('metrics')->key('totals')->title('Totals')->cards([
                MetricCard::make('Orders')->value(fn () => 12),
                MetricCard::make('Revenue')->value(fn () => 3400),
            ])->build())
            ->build();
    }
}
