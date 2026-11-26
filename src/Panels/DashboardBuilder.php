<?php

declare(strict_types=1);

namespace Entelechy\Architect\Panels;

use Entelechy\Architect\Panels\Contracts\Panel;
use Entelechy\Architect\Support\LiveRefresh;

/**
 * Fluent builder for a dashboard composed of multiple panels.
 *
 * Usage:
 *   Architect::dashboard('home')
 *       ->panel(StatsPanel::make()->cards([...]), span: 12)
 *       ->panel(ChartPanel::make()->style('area'), span: 8)
 *       ->panel(EmbeddedTablePanel::make()->definition(RecentOrdersTable::class), span: 4)
 *       ->build();
 */
final class DashboardBuilder
{
    /** @var array<int, array{panel: Panel, span: int}> */
    private array $panels = [];

    private ?LiveRefresh $liveRefresh = null;

    private function __construct(private string $key) {}

    public static function make(string $key): static
    {
        return new self($key);
    }

    public function panel(Panel $panel, int $span = 12): static
    {
        $this->panels[] = ['panel' => $panel, 'span' => $span];

        return $this;
    }

    /**
     * Keeps the dashboard fresh: re-renders every panel every $seconds, but only while the browser tab is visible and online
     * (it catches up at once when shown again), waits longer after failed refreshes, and shows "Updated 12 s ago" with a pause button.
     *
     * @param  int  $seconds  Seconds between refreshes; 5 or more.
     */
    public function liveRefresh(int $seconds = 30, bool $pauseWhenHidden = true, bool $indicator = true): static
    {
        $this->liveRefresh = LiveRefresh::make($seconds, $pauseWhenHidden, $indicator);

        return $this;
    }

    public function build(): ArchitectDashboardDefinition
    {
        return new ArchitectDashboardDefinition(
            key: $this->key,
            panels: $this->panels,
            liveRefresh: $this->liveRefresh,
        );
    }
}
