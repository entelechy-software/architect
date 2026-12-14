<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Panels;

use Entelechy\Architect\Panels\Panels\ChartPanel;
use Entelechy\Architect\Tests\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;

final class ChartPanelTest extends TestCase
{
    private function render(ChartPanel $panel): string
    {
        return view('architect::panels.partials.chart', ['panel' => $panel, 'def' => $panel->build(), 'panelIndex' => 3])->render();
    }

    #[Test]
    public function it_draws_through_architect_chart_and_names_the_graphic_with_a_data_table(): void
    {
        $panel = ChartPanel::make()->title('Members')->style('area')->series(static fn (): array => [
            'series' => [['name' => 'New', 'data' => [[1767225600000, 4], [1767312000000, 9]]]],
        ]);

        $html = $this->render($panel);

        self::assertStringContainsString('x-data="architectChart(', $html);
        self::assertStringContainsString('role="group"', $html);
        self::assertStringContainsString('aria-label="Members. 1 series, 2 points"', $html);
        self::assertStringContainsString('wire:ignore', $html);
        self::assertStringContainsString('<table', $html);
        self::assertStringNotContainsString('data-series', $html);
    }

    #[Test]
    public function it_builds_the_shape_of_each_style(): void
    {
        $bar = ChartPanel::make()->style('bar')->series(static fn (): array => ['series' => [['name' => 'A', 'data' => [1, 2]]], 'categories' => ['x', 'y'], 'stacked' => true])->chartConfig();
        self::assertSame(['x', 'y'], $bar['categories']);
        self::assertTrue($bar['stacked']);

        $pie = ChartPanel::make()->style('pie')->series(static fn (): array => ['series' => [10, 20], 'labels' => ['a', 'b']])->chartConfig();
        self::assertSame('donut', $pie['type']);
        self::assertSame(['a', 'b'], $pie['labels']);

        $line = ChartPanel::make()->series(static fn (): array => ['series' => [['name' => 'A', 'data' => [[1, 2]]]], 'granularity' => 'M'])->chartConfig();
        self::assertSame('M', $line['granularity']);
    }

    #[Test]
    public function an_empty_or_missing_series_shows_the_empty_state(): void
    {
        self::assertNull(ChartPanel::make()->chartConfig());
        self::assertNull(ChartPanel::make()->series(static fn (): array => [])->chartConfig());
        self::assertNull(ChartPanel::make()->requiresDateRange()->series(static fn (): array => ['series' => [['name' => 'A', 'data' => [[1, 2]]]]])->chartConfig());
        self::assertStringContainsString('No data to show.', $this->render(ChartPanel::make()->title('Empty')));
    }

    #[Test]
    public function a_shape_that_does_not_fit_the_style_throws(): void
    {
        $bad = [
            ChartPanel::make()->series(static fn (): string => 'nope'),
            ChartPanel::make()->series(static fn (): array => ['series' => 'x']),
            ChartPanel::make()->series(static fn (): array => ['series' => [1, 2]]),
            ChartPanel::make()->style('donut')->series(static fn (): array => ['series' => [1, 2], 'labels' => ['only one']]),
            ChartPanel::make()->style('donut')->series(static fn (): array => ['series' => [['name' => 'A', 'data' => [1]]], 'labels' => ['a']]),
            ChartPanel::make()->style('line')->series(static fn (): array => ['series' => [['name' => 'A', 'data' => [1]]], 'categories' => ['a']]),
            ChartPanel::make()->series(static fn (): array => ['series' => [['name' => 'A', 'data' => [[1, 2]]]], 'granularity' => 'X']),
            ChartPanel::make()->style('radar')->series(static fn (): array => ['series' => [['name' => 'A', 'data' => [1]]]]),
        ];

        foreach ($bad as $index => $panel) {
            try {
                $panel->chartConfig();
                self::fail("Expected case {$index} to throw.");
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
