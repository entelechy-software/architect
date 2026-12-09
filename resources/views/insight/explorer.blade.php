@php
    /** @var \Entelechy\Architect\Insight\Explorer\ExplorerBuilder $builder */
    /** @var \Entelechy\Architect\Insight\Explorer\ExplorerResult|null $result */
    $denied = $denied ?? false;
    $mode = $state['mode'] ?? 'rows';
    $isSummary = $mode === 'summary';
    $operatorLabels = \Entelechy\Architect\Insight\Explorer\ExplorerState::operatorsFor('string')
        + \Entelechy\Architect\Insight\Explorer\ExplorerState::operatorsFor('number')
        + \Entelechy\Architect\Insight\Explorer\ExplorerState::operatorsFor('boolean')
        + \Entelechy\Architect\Insight\Explorer\ExplorerState::operatorsFor('date');
    $noValue = ['empty', 'not_empty', 'true', 'false'];
    $draftOperators = $draftOperators ?? [];
    $draftType = $draftType ?? null;
    $inputType = match ($draftType) { 'number' => 'number', 'date', 'datetime' => 'date', default => 'text' };
    $measureColumns = $measureColumns ?? [];
    $groupField = ! $denied && ($state['group']['by'] ?? '') !== '' ? $builder->schema()->field($state['group']['by']) : null;
    $filterText = function (array $filter) use ($builder, $operatorLabels, $noValue): string {
        $text = $builder->labelFor($filter['column']).' '.__($operatorLabels[$filter['op']] ?? $filter['op']);

        if (in_array($filter['op'], $noValue, true)) {
            return $text;
        }

        return $text.' '.$filter['value'].($filter['op'] === 'between' ? ' – '.$filter['value2'] : '');
    };
    $measureText = fn (array $measure): string => $measure['fn'] === 'count'
        ? __('Count')
        : __(['sum' => 'Sum of :c', 'avg' => 'Average of :c', 'min' => 'Lowest :c', 'max' => 'Highest :c'][$measure['fn']], ['c' => $builder->labelFor($measure['column'])]);
@endphp
<div class="arch-explorer" data-arch-explorer="{{ $builder->getName() }}" data-mode="{{ $mode }}" x-data="{ copied: false }">
    @if ($denied)
        <div class="arch-explorer__denied" role="alert"><i class="fas fa-lock" aria-hidden="true"></i> {{ __('You do not have access to this explorer.') }}</div>
    @else
        <div class="arch-explorer__bar">
            <div class="arch-explorer__title">{{ $builder->getTitle() }}</div>
            @if ($summary)
                <div class="arch-explorer__modes" role="group" aria-label="{{ __('View') }}">
                    <button type="button" class="arch-button" data-size="sm" data-variant="{{ $isSummary ? 'outline' : 'solid' }}" data-color="{{ $isSummary ? 'secondary' : 'primary' }}" aria-pressed="{{ $isSummary ? 'false' : 'true' }}" wire:click="setMode('rows')">{{ __('Rows') }}</button>
                    <button type="button" class="arch-button" data-size="sm" data-variant="{{ $isSummary ? 'solid' : 'outline' }}" data-color="{{ $isSummary ? 'primary' : 'secondary' }}" aria-pressed="{{ $isSummary ? 'true' : 'false' }}" wire:click="setMode('summary')">{{ __('Summary') }}</button>
                </div>
            @endif
            <div class="arch-explorer__actions">
                <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="secondary"
                        x-on:click="navigator.clipboard.writeText(window.location.href).then(() => { copied = true; setTimeout(() => copied = false, 1800); })">
                    <i class="fas fa-link" aria-hidden="true"></i> <span x-text="copied ? @js(__('Copied')) : @js(__('Copy link'))">{{ __('Copy link') }}</span>
                </button>
                @if ($builder->isExportable())
                    <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="secondary" wire:click="export" wire:loading.attr="disabled" wire:target="export">
                        <i class="fas fa-download" aria-hidden="true"></i> {{ __('Download CSV') }}
                    </button>
                @endif
                <button type="button" class="arch-button" data-size="sm" data-variant="ghost" data-color="secondary" wire:click="resetQuery">{{ __('Reset') }}</button>
            </div>
        </div>

        <div class="arch-explorer__controls">
            @if (! $isSummary)
                <fieldset class="arch-explorer__panel" data-panel="columns">
                    <legend>{{ __('Columns') }}</legend>
                    <div class="arch-explorer__checks">
                        @foreach ($builder->getColumns() as $key => $label)
                            <label class="arch-explorer__check">
                                <input type="checkbox" wire:model.live="state.columns" value="{{ $key }}" @disabled(count($state['columns']) === 1 && in_array($key, $state['columns'], true))>
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @else
                <fieldset class="arch-explorer__panel" data-panel="summary">
                    <legend>{{ __('Summary') }}</legend>
                    <div class="arch-explorer__row">
                        <label class="arch-explorer__field">
                            <span>{{ __('Group by') }}</span>
                            <select class="arch-select" wire:model.live="state.group.by">
                                <option value="">{{ __('Nothing (one total)') }}</option>
                                @foreach ($builder->getGroups() as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        @if ($groupField?->isTemporal())
                            <label class="arch-explorer__field">
                                <span>{{ __('Per') }}</span>
                                <select class="arch-select" wire:model.live="state.group.bucket">
                                    @foreach (\Entelechy\Architect\Insight\Explorer\ExplorerState::BUCKETS as $bucket)
                                        <option value="{{ $bucket }}">{{ __($bucket) }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                    </div>
                    <div class="arch-explorer__row">
                        <label class="arch-explorer__field">
                            <span>{{ __('Measure') }}</span>
                            <select class="arch-select" wire:model.live="draftFunction">
                                <option value="">{{ __('Choose…') }}</option>
                                @foreach ($builder->getAggregates() as $function)
                                    <option value="{{ $function }}">{{ $function === 'count' ? __('Count') : __(['sum' => 'Sum', 'avg' => 'Average', 'min' => 'Lowest', 'max' => 'Highest'][$function]) }}</option>
                                @endforeach
                            </select>
                        </label>
                        @if ($draftFunction !== '' && $draftFunction !== 'count')
                            <label class="arch-explorer__field">
                                <span>{{ __('of') }}</span>
                                <select class="arch-select" wire:model="draftMeasureColumn">
                                    <option value="">{{ __('Choose…') }}</option>
                                    @foreach ($measureColumns[$draftFunction] ?? [] as $key)
                                        <option value="{{ $key }}">{{ $builder->labelFor($key) }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                        <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="primary" wire:click="addMeasure">{{ __('Add measure') }}</button>
                    </div>
                    @error('measure') <p class="arch-explorer__error" role="alert">{{ $message }}</p> @enderror
                    <ul class="arch-explorer__chips" aria-label="{{ __('Measures') }}">
                        @foreach ($state['measures'] as $index => $measure)
                            <li class="arch-explorer__chip" wire:key="ex-measure-{{ $index }}">
                                <span>{{ $measureText($measure) }}</span>
                                <button type="button" wire:click="removeMeasure({{ $index }})" aria-label="{{ __('Remove :what', ['what' => $measureText($measure)]) }}"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                            </li>
                        @endforeach
                    </ul>
                </fieldset>
            @endif

            @if ($builder->getFilters() !== [])
                <fieldset class="arch-explorer__panel" data-panel="filters">
                    <legend>{{ __('Filters') }}</legend>
                    <div class="arch-explorer__row">
                        <label class="arch-explorer__field">
                            <span>{{ __('Column') }}</span>
                            <select class="arch-select" wire:model.live="draftColumn">
                                <option value="">{{ __('Choose…') }}</option>
                                @foreach ($builder->getFilters() as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        @if ($draftOperators !== [])
                            <label class="arch-explorer__field">
                                <span>{{ __('Is') }}</span>
                                <select class="arch-select" wire:model.live="draftOp">
                                    @foreach ($draftOperators as $op => $opLabel)
                                        <option value="{{ $op }}">{{ __($opLabel) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            @if (! in_array($draftOp, $noValue, true))
                                <label class="arch-explorer__field">
                                    <span>{{ __('Value') }}</span>
                                    <input class="arch-input" type="{{ $inputType }}" @if ($inputType === 'number') step="any" @endif maxlength="255" wire:model="draftValue" wire:keydown.enter.prevent="addFilter">
                                </label>
                                @if ($draftOp === 'between')
                                    <label class="arch-explorer__field">
                                        <span>{{ __('and') }}</span>
                                        <input class="arch-input" type="{{ $inputType }}" @if ($inputType === 'number') step="any" @endif maxlength="255" wire:model="draftValue2" wire:keydown.enter.prevent="addFilter">
                                    </label>
                                @endif
                            @endif
                            <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="primary" wire:click="addFilter">{{ __('Add filter') }}</button>
                        @endif
                    </div>
                    @error('draft') <p class="arch-explorer__error" role="alert">{{ $message }}</p> @enderror
                    <ul class="arch-explorer__chips" aria-label="{{ __('Active filters') }}">
                        @foreach ($state['filters'] as $index => $filter)
                            <li class="arch-explorer__chip" wire:key="ex-filter-{{ $index }}">
                                <span>{{ $filterText($filter) }}</span>
                                <button type="button" wire:click="removeFilter({{ $index }})" aria-label="{{ __('Remove filter :what', ['what' => $filterText($filter)]) }}"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                            </li>
                        @endforeach
                    </ul>
                </fieldset>
            @endif
        </div>

        <div class="arch-explorer__status" role="status" aria-live="polite" wire:loading.class="is-loading">
            @if ($result->total === 0)
                {{ $isSummary && $state['measures'] === [] ? __('Add a measure to summarise the rows.') : __('No rows match.') }}
            @else
                @if ($isSummary)
                    {{ ($state['group']['by'] ?? '') === '' ? __('Totals') : trans_choice('{1} :count group|[2,*] :count groups', $result->total, ['count' => $result->total]) }}
                @else
                    {{ __('Showing :from–:to of :total rows', ['from' => $result->from(), 'to' => $result->to(), 'total' => $result->total]) }}
                @endif
            @endif
            @if ($result->truncated)
                <span class="arch-explorer__notice">{{ __('Only the first :max are reachable; narrow the filters to see the rest.', ['max' => \Illuminate\Support\Number::format($builder->getMaxRows(), locale: \Entelechy\Architect\Support\LocaleFormatter::locale())]) }}</span>
            @endif
        </div>

        @if ($result->headers !== [] && ($result->total > 0 || ! $isSummary))
            <div class="arch-explorer__scroll">
                <table class="arch-explorer__table">
                    <thead>
                        <tr>
                            @foreach ($result->headers as $header)
                                @php
                                    $sorted = ($state['sort']['by'] ?? null) === $header['sortKey'];
                                @endphp
                                <th scope="col" @class(['is-numeric' => $header['numeric']]) @if ($header['sortKey'] !== null) aria-sort="{{ $sorted ? ($state['sort']['dir'] === 'desc' ? 'descending' : 'ascending') : 'none' }}" @endif>
                                    @if ($header['sortKey'] !== null)
                                        <button type="button" class="arch-explorer__sort" wire:click="sortBy(@js($header['sortKey']))">
                                            {{ $header['label'] }}
                                            <i class="fas {{ $sorted ? ($state['sort']['dir'] === 'desc' ? 'fa-sort-down' : 'fa-sort-up') : 'fa-sort' }}" aria-hidden="true"></i>
                                        </button>
                                    @else
                                        {{ $header['label'] }}
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($result->rows as $rowIndex => $row)
                            <tr wire:key="ex-row-{{ $result->page }}-{{ $rowIndex }}">
                                @foreach ($row as $cellIndex => $cell)
                                    <td @class(['is-numeric' => $result->headers[$cellIndex]['numeric'] ?? false])>{{ $cell }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($result->totals !== null && $result->total > 0)
                        <tfoot>
                            <tr>
                                @foreach ($result->totals as $cellIndex => $cell)
                                    <td @class(['is-numeric' => $result->headers[$cellIndex]['numeric'] ?? false])>{{ $cell }}</td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        @endif

        @if ($result->pages > 1)
            <nav class="arch-explorer__pager" aria-label="{{ __('Pages') }}">
                <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="secondary" wire:click="goToPage({{ $result->page - 1 }})" @disabled($result->page <= 1)>{{ __('Previous') }}</button>
                <span>{{ __('Page :page of :pages', ['page' => $result->page, 'pages' => $result->pages]) }}</span>
                <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="secondary" wire:click="goToPage({{ $result->page + 1 }})" @disabled($result->page >= $result->pages)>{{ __('Next') }}</button>
            </nav>
        @endif
    @endif
</div>
