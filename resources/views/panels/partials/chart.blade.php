@php
/**
 * @var \Entelechy\Architect\Panels\Panels\ChartPanel $panel
 * @var \Entelechy\Architect\Panels\ArchitectPanelDefinition $def
 * @var int $panelIndex  Stable index passed by panels/engine.blade.php for deterministic IDs.
 */
$chartConfig = $panel->chartConfig();
$chartCaption = $def->title ?: __('architect::architect.chart_default_title');
// The graphic is not readable to everyone: name it, say how much it shows, and offer the same numbers as a table.
$chartTable = $chartConfig === null ? null : \Entelechy\Architect\Support\ChartDataTable::from($chartConfig, (string) $chartConfig['granularity']);
$chartLabel = $chartTable === null
    ? $chartCaption
    : $chartCaption.'. '.__('architect::architect.chart_summary', ['series' => $chartTable['series'], 'points' => $chartTable['points']]);
@endphp

<div class="arch-panel arch-panel--chart">
    @if ($def->title)
        <h3 class="arch-panel__title">{{ $def->title }}</h3>
    @endif
    @if ($chartConfig === null)
        <p class="arch-panel__empty">{{ __('architect::architect.chart_no_data') }}</p>
    @else
        {{-- wire:ignore: ApexCharts owns this element, so a Livewire re-render of the dashboard must not replace it. --}}
        <div class="arch-chart" id="arch-chart-{{ $panelIndex }}" data-style="{{ $panel->getStyle() }}" role="group" aria-label="{{ $chartLabel }}"
             wire:ignore x-data="architectChart(@js($chartConfig))" style="min-height: 300px;"></div>
        @if ($chartTable !== null)
            <x-architect::chart-data :table="$chartTable" :caption="$chartCaption" />
        @endif
    @endif
</div>
