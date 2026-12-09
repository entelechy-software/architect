<div data-arch-root data-loading="{{ $isLoading ? 'true' : 'false' }}"
     @if ($definition->pollSeconds) wire:poll.{{ $definition->pollSeconds }}s @endif>
    @if ($hasError)
        <x-architect::callout type="danger">{{ $errorMessage }}</x-architect::callout>
    @else
        @if ($definition->liveRefresh)
            <x-architect::live-refresh-status :options="$definition->liveRefresh" name="stat" />
        @endif
        @if ($definition->requiresDateRange || $hasChart)
            <div class="arch-card mb-4"><div class="arch-card-body flex flex-wrap items-center gap-3">
                @if ($definition->requiresDateRange)
                    @include('architect::stats.partials.date-filter', ['dateFrom' => $dateFrom, 'dateTo' => $dateTo])
                @endif
                @if ($hasChart)
                    <span class="text-xs text-gray-500">{{ __('architect::architect.stats_period') }}</span>
                    @foreach (['H' => 'stats_hourly', 'D' => 'stats_daily', 'M' => 'stats_monthly', 'A' => 'stats_annually'] as $gKey => $label)
                        <button type="button" wire:click="updateGranularity('{{ $gKey }}')"
                                class="arch-btn arch-btn-xs {{ $granularity === $gKey ? 'arch-btn-secondary' : 'arch-btn-outline-secondary' }}">
                            {{ __('architect::architect.'.$label) }}
                        </button>
                    @endforeach
                @endif
            </div></div>
        @endif
        @include('architect::stats.render-section', [
            'section' => $definition,
            'data' => $resolvedSections[0] ?? [],
            'granularity' => $granularity,
            'sectionKey' => null,
        ])
    @endif
</div>
