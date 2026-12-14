<?php

declare(strict_types=1);

namespace Entelechy\Architect\Panels\Panels;

use Closure;
use Entelechy\Architect\Panels\ArchitectPanelDefinition;
use Entelechy\Architect\Panels\Contracts\Panel;
use InvalidArgumentException;

/**
 * Panel that renders an ApexCharts-powered chart, with the same data offered as a table for assistive technology.
 *
 * Usage:
 *   ChartPanel::make()
 *       ->title('New Members')
 *       ->style('area')
 *       ->series(fn () => ['series' => [['name' => 'Members', 'data' => [[1767225600000, 4], [1767312000000, 9]]]]])
 *
 * The series closure takes no arguments (a static dashboard has no date range) and returns the shape of the chart style:
 *
 *   line, area, or bar over time   ['series' => [['name' => 'A', 'data' => [[timestamp_ms, value], ...]]], 'granularity' => 'H'|'D'|'M'|'A']
 *   bar by category                ['series' => [['name' => 'A', 'data' => [1, 2, 3]]], 'categories' => ['x', 'y', 'z'], 'horizontal' => false, 'stacked' => false]
 *   donut or pie                   ['series' => [10, 20, 30], 'labels' => ['x', 'y', 'z']]
 *
 * A shape that does not fit the style throws, so a mistake is seen in development rather than as an empty box.
 */
class ChartPanel implements Panel
{
    protected ?string $title = null;

    protected string $style = 'line';

    protected ?Closure $seriesCallable = null;

    protected bool $dateRangeRequired = false;

    final public function __construct() {}

    public static function make(): static
    {
        return new static;
    }

    public function title(string $title): static
    {
        $clone = clone $this;
        $clone->title = $title;

        return $clone;
    }

    /** @param 'line'|'area'|'bar'|'donut'|'pie' $style */
    public function style(string $style): static
    {
        $clone = clone $this;
        $clone->style = $style;

        return $clone;
    }

    public function series(Closure $callable): static
    {
        $clone = clone $this;
        $clone->seriesCallable = $callable;

        return $clone;
    }

    /**
     * Marks a chart that needs a date range. Static dashboards have none, so such a chart shows its empty state; use the
     * stats dashboard for date-ranged charts.
     */
    public function requiresDateRange(bool $condition = true): static
    {
        $clone = clone $this;
        $clone->dateRangeRequired = $condition;

        return $clone;
    }

    public function getType(): string
    {
        return 'chart';
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getStyle(): string
    {
        return $this->style;
    }

    public function getSeriesCallable(): ?Closure
    {
        return $this->seriesCallable;
    }

    public function isDateRangeRequired(): bool
    {
        return $this->dateRangeRequired;
    }

    /**
     * The configuration `architectChart` draws, or null when there is nothing to draw (no series closure, or a date range is
     * required, or the closure returned no series).
     *
     * @return array<string, mixed>|null
     */
    public function chartConfig(): ?array
    {
        if ($this->seriesCallable === null || $this->dateRangeRequired) {
            return null;
        }

        $data = ($this->seriesCallable)();
        if ($data === [] || $data === null) {
            return null;
        }
        if (! is_array($data) || ! isset($data['series']) || ! is_array($data['series']) || ! array_is_list($data['series'])) {
            throw new InvalidArgumentException('A chart panel series closure must return an array with a list under "series".');
        }
        if ($data['series'] === []) {
            return null;
        }

        $style = $this->style;
        if (! in_array($style, ['line', 'area', 'bar', 'donut', 'pie'], true)) {
            throw new InvalidArgumentException("A chart panel style must be line, area, bar, donut or pie, '{$style}' given.");
        }

        $config = ['type' => $style === 'pie' ? 'donut' : $style, 'title' => $this->title, 'series' => $data['series'], 'categories' => null, 'horizontal' => false, 'stacked' => false, 'labels' => null, 'granularity' => 'D'];

        if (in_array($style, ['donut', 'pie'], true)) {
            $labels = $data['labels'] ?? null;
            if (! is_array($labels) || ! array_is_list($labels) || count($labels) !== count($data['series']) || array_filter($data['series'], static fn (mixed $v): bool => ! is_int($v) && ! is_float($v)) !== []) {
                throw new InvalidArgumentException('A donut or pie chart panel needs a list of numbers under "series" and one entry under "labels" for each.');
            }
            $config['labels'] = array_map(static fn (mixed $label): string => (string) $label, $labels);

            return $config;
        }

        foreach ($data['series'] as $line) {
            if (! is_array($line) || ! isset($line['data']) || ! is_array($line['data'])) {
                throw new InvalidArgumentException('Each series of a line, area or bar chart panel needs a "data" list.');
            }
        }

        if (isset($data['categories'])) {
            if ($style !== 'bar' || ! is_array($data['categories']) || ! array_is_list($data['categories'])) {
                throw new InvalidArgumentException('"categories" is a list that belongs to a bar chart panel.');
            }
            $config['categories'] = array_map(static fn (mixed $category): string => (string) $category, $data['categories']);
            $config['horizontal'] = (bool) ($data['horizontal'] ?? false);
            $config['stacked'] = (bool) ($data['stacked'] ?? false);
        } elseif (isset($data['granularity'])) {
            if (! in_array($data['granularity'], ['H', 'D', 'M', 'A'], true)) {
                throw new InvalidArgumentException('A chart panel granularity must be H, D, M or A.');
            }
            $config['granularity'] = $data['granularity'];
        }

        return $config;
    }

    public function build(): ArchitectPanelDefinition
    {
        return new ArchitectPanelDefinition(
            type: $this->getType(),
            title: $this->title,
            config: [
                'style' => $this->style,
                'requiresDateRange' => $this->dateRangeRequired,
            ],
            panel: $this,
        );
    }
}
