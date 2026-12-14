@props(['table', 'caption'])
{{-- The data behind a chart as a real table, behind a disclosure: the same numbers without the graphic. --}}
<details {{ $attributes->class(['arch-chart-data']) }}>
    <summary class="arch-chart-data__summary">{{ __('architect::architect.chart_view_data') }}</summary>
    <div class="arch-chart-data__scroll" role="region" tabindex="0" aria-label="{{ $caption }}">
        <table class="arch-chart-data__table">
            <caption class="arch-sr-only">{{ $caption }}</caption>
            <thead><tr>@foreach ($table['headers'] as $__i => $__header)<th scope="col">{{ $__header !== '' ? $__header : ($__i === 0 ? __('architect::architect.chart_label_column') : __('architect::architect.chart_value_column')) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($table['rows'] as $__row)
                    <tr>@foreach ($__row as $__i => $__cell)@if ($__i === 0)<th scope="row">{{ $__cell }}</th>@else<td>{{ $__cell }}</td>@endif @endforeach</tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($table['truncated'])<p class="arch-chart-data__note">{{ __('architect::architect.chart_data_truncated', ['shown' => count($table['rows']), 'total' => $table['points']]) }}</p>@endif
</details>
