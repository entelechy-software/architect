<?php

declare(strict_types=1);

namespace Workbench\App\Stats;

use Entelechy\Architect\Stats\ArchitectStatDefinition;
use Entelechy\Architect\Stats\Contracts\ProvidesStatDefinition;
use Entelechy\Architect\Stats\Elements\MetricCard;
use Entelechy\Architect\Stats\StatBuilder;
use Workbench\App\Models\Project;

/** Metric cards and two table sections; the Export button downloads both tables as an Excel workbook. */
final class SalesDashboard implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        $cards = StatBuilder::make()->type('metrics')->key('totals')->title('Totals')->columns(3)->cards([
            MetricCard::make('Projects')->icon('fas fa-folder')->value(fn () => Project::query()->count()),
            MetricCard::make('Active')->icon('fas fa-bolt')->value(fn () => Project::query()->where('active', true)->count()),
            MetricCard::make('Budget')->icon('fas fa-sterling-sign')->value(fn () => (int) Project::query()->sum('budget')),
        ])->build();

        $byStatus = StatBuilder::make()->type('table')->key('by-status')->title('By status')
            ->data(fn () => [
                'columns' => ['Status', 'Projects'],
                'rows' => Project::query()->selectRaw('status, count(*) as total')->groupBy('status')->orderBy('status')
                    ->get()->map(fn ($row) => [$row->status, (int) $row->total])->all(),
            ])->build();

        $largest = StatBuilder::make()->type('table')->key('largest')->title('Largest budgets')
            ->data(fn () => [
                'columns' => ['Project', 'Budget'],
                'rows' => Project::query()->orderByDesc('budget')->limit(5)->get()
                    ->map(fn (Project $project) => [$project->name, $project->budget])->all(),
            ])->build();

        return StatBuilder::make()->type('dashboard')->key('workbench-sales')->title('Sales')->export()
            ->section($cards, 12)
            ->section($byStatus, 6)
            ->section($largest, 6)
            ->build();
    }
}
