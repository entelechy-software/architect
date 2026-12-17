{{--
    Stats table section — read-only summary table. No CRUD actions.

    Variables:
        $section  ArchitectStatDefinition (type = 'table')
        $data     array{
                    columns: string[],
                    rows: array[],
                    totals?: array|null,
                  }
--}}
@php
    $columns    = $data['columns'] ?? [];
    $rows       = $data['rows']    ?? [];
    $totals     = $data['totals']  ?? null;
    $scrollable = $section->scrollableHeight !== null;
@endphp

<div class="arch-card">
    @if ($section->title)
        <div class="arch-card-header">
            <h6 class="arch-card-title">{{ $section->title }}</h6>
        </div>
    @endif
    <div class="arch-card-body p-0">
        @if (empty($rows))
            <p class="text-sm text-gray-600 dark:text-gray-400 px-4 py-3">{{ __('architect::architect.stats_no_data_period') }}</p>
        @elseif ($scrollable)
            {{-- Sticky header + scrolling body --}}
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="{{ $section->title ?? __('architect::architect.stats_export_sheet') }}">
                <table class="w-full text-sm text-start">
                    <thead class="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <tr>
                            @foreach ($columns as $col)
                                <th class="px-4 py-2.5 font-medium">{{ $col }}</th>
                            @endforeach
                        </tr>
                    </thead>
                </table>
                <div class="overflow-y-auto" tabindex="0" role="region" aria-label="{{ $section->title ?? __('architect::architect.stats_export_sheet') }}" style="max-height: {{ $section->scrollableHeight }}px">
                    <table class="w-full text-sm text-start">
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach ($rows as $row)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                                    @foreach ($row as $cell)
                                        <td class="px-4 py-2.5 text-gray-700 dark:text-gray-300">{{ $cell !== null ? $cell : '' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($totals !== null)
                    <table class="w-full text-sm text-start border-t-2 border-gray-200 dark:border-gray-600">
                        <tbody>
                            <tr class="bg-gray-50 dark:bg-gray-700/50 font-semibold">
                                @foreach ($totals as $cell)
                                    <td class="px-4 py-2.5 text-gray-800 dark:text-gray-200">{{ $cell !== null ? $cell : '' }}</td>
                                @endforeach
                            </tr>
                        </tbody>
                    </table>
                @endif
            </div>
        @else
            {{-- Standard non-scrolling table --}}
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="{{ $section->title ?? __('architect::architect.stats_export_sheet') }}">
                <table class="w-full text-sm text-start">
                    <thead class="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <tr>
                            @foreach ($columns as $col)
                                <th class="px-4 py-2.5 font-medium">{{ $col }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach ($rows as $row)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                                @foreach ($row as $cell)
                                    <td class="px-4 py-2.5 text-gray-700 dark:text-gray-300">{{ $cell !== null ? $cell : '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        @if ($totals !== null)
                            <tr class="bg-gray-50 dark:bg-gray-700/50 font-semibold border-t-2 border-gray-200 dark:border-gray-600">
                                @foreach ($totals as $cell)
                                    <td class="px-4 py-2.5 text-gray-800 dark:text-gray-200">{{ $cell !== null ? $cell : '' }}</td>
                                @endforeach
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
