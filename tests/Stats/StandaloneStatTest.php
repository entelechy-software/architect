<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Stats;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Stats\ArchitectStatDefinition;
use Entelechy\Architect\Stats\Contracts\ProvidesStatDefinition;
use Entelechy\Architect\Stats\DateRange;
use Entelechy\Architect\Stats\Elements\MetricCard;
use Entelechy\Architect\Stats\Livewire\DashboardEngine;
use Entelechy\Architect\Stats\StatBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Livewire\Livewire;

final class StandaloneStatTest extends TestCase
{
    public function test_standalone_metrics_resolve_live_values_without_dashboard_edit_controls(): void
    {
        Livewire::test(DashboardEngine::class, ['definitionClass' => StandaloneMetricsDefinition::class])
            ->assertSet('hasError', false)
            ->assertSee('Open cases')
            ->assertSee('42')
            ->assertSeeHtml('wire:poll.10s')
            ->assertDontSee('Customise');
    }

    public function test_standalone_chart_resolves_date_range_and_granularity(): void
    {
        Livewire::test(DashboardEngine::class, ['definitionClass' => StandaloneChartDefinition::class])
            ->assertSet('hasError', false)
            ->assertSee('Activity')
            ->assertSee('Daily')
            ->assertSee('daily series')
            ->call('updateGranularity', 'M')
            ->assertSee('monthly series');
    }

    public function test_standalone_table_and_crosstab_render_resolved_data(): void
    {
        Livewire::test(DashboardEngine::class, ['definitionClass' => StandaloneTableDefinition::class])
            ->assertSet('hasError', false)->assertSee('Region')->assertSee('North');
        Livewire::test(DashboardEngine::class, ['definitionClass' => StandaloneCrosstabDefinition::class])
            ->assertSet('hasError', false)->assertSee('Category')->assertSee('Group A');
    }

    public function test_standalone_callback_failure_is_reported_as_an_error(): void
    {
        Livewire::test(DashboardEngine::class, ['definitionClass' => FailingStandaloneDefinition::class])
            ->assertSet('hasError', true)
            ->assertDontSee('Secret result');
    }

    public function test_standalone_permission_is_enforced(): void
    {
        $this->app->bind(PermissionResolver::class, fn () => new class implements PermissionResolver
        {
            public function can(?Authenticatable $user, string $node): bool
            {
                return false;
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return false;
            }
        });
        Livewire::test(DashboardEngine::class, ['definitionClass' => RestrictedStandaloneDefinition::class])
            ->assertSet('hasError', true)
            ->assertDontSee('Secret result');
    }
}

final class StandaloneMetricsDefinition implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        return StatBuilder::make()->type('metrics')->title('Open cases')->poll(10)
            ->cards([MetricCard::make('Open cases')->live(fn () => 42)])->build();
    }
}

final class StandaloneChartDefinition implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        return StatBuilder::make()->type('chart')->title('Activity')
            ->series(fn (DateRange $range, string $granularity, Container $app) => [
                ['name' => $granularity === 'M' ? 'monthly series' : 'daily series', 'data' => []],
            ])->build();
    }
}

final class StandaloneTableDefinition implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        return StatBuilder::make()->type('table')
            ->data(fn () => ['columns' => ['Region'], 'rows' => [['North']]])->build();
    }
}

final class StandaloneCrosstabDefinition implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        return StatBuilder::make()->type('crosstab')
            ->data(fn () => ['rowLabel' => 'Category', 'columns' => ['Count'], 'rows' => [['label' => 'Group A', 'counts' => [3]]]])->build();
    }
}

final class FailingStandaloneDefinition implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        return StatBuilder::make()->type('table')
            ->data(fn () => throw new \RuntimeException('Failed to fetch Secret result'))->build();
    }
}

final class RestrictedStandaloneDefinition implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        return StatBuilder::make()->type('table')->permission('stats.nonexistent')
            ->data(fn () => ['columns' => ['Secret result'], 'rows' => [['Secret result']]])->build();
    }
}
