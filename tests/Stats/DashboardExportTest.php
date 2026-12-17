<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Stats;

use Entelechy\Architect\Stats\ArchitectStatDefinition;
use Entelechy\Architect\Stats\Contracts\ProvidesStatDefinition;
use Entelechy\Architect\Stats\Livewire\DashboardEngine;
use Entelechy\Architect\Stats\StatBuilder;
use Entelechy\Architect\Tests\TestCase;
use Maatwebsite\Excel\ExcelServiceProvider;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardExportTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), ExcelServiceProvider::class];
    }

    public function test_the_dashboard_exports_each_table_section_as_a_sheet(): void
    {
        $engine = app(DashboardEngine::class);
        $engine->definitionClass = ExportingDashboardDefinition::class;

        $response = $engine->export();

        $this->assertInstanceOf(BinaryFileResponse::class, $response);

        $book = IOFactory::load($response->getFile()->getPathname());

        $this->assertSame(['Regions', 'Products'], $book->getSheetNames());
        $this->assertSame('North', $book->getSheetByName('Regions')?->getCell('A2')->getValue());
    }

    public function test_only_the_visible_sections_are_exported(): void
    {
        $engine = app(DashboardEngine::class);
        $engine->definitionClass = ExportingDashboardDefinition::class;

        $book = IOFactory::load($engine->export(['products'])->getFile()->getPathname());

        $this->assertSame(['Products'], $book->getSheetNames());
    }
}

final class ExportingDashboardDefinition implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        return StatBuilder::make()->type('dashboard')->title('Sales')->export()
            ->section(StatBuilder::make()->type('table')->key('regions')->title('Regions')
                ->data(fn () => ['columns' => ['Region'], 'rows' => [['North'], ['South']]])->build())
            ->section(StatBuilder::make()->type('table')->key('products')->title('Products')
                ->data(fn () => ['columns' => ['Product'], 'rows' => [['Widget']]])->build())
            ->build();
    }
}
