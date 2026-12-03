{{-- Step 3: Confirm --}}
@php
    $importable = $validCount;
    if ($skipDuplicates) {
        $importable = $validCount - $duplicateCount;
        if ($importable < 0) { $importable = 0; }
    }
@endphp

<div class="text-center py-4">
    <i class="fas fa-cloud-upload-alt fa-3x text-primary-600 dark:text-primary-400 mb-3"></i>
    <h4>{{ __('architect::architect.import_ready') }}</h4>
    <p class="text-gray-500 dark:text-gray-400">{{ __('architect::architect.import_review_summary') }}</p>

    <div class="inline-block text-start mt-3">
        <table class="arch-table arch-table-sm arch-table-borderless mb-0">
            <tbody>
                <tr>
                    <th class="pe-4">{{ __('architect::architect.import_total_rows') }}</th>
                    <td>{{ count($parsedRows) }}</td>
                </tr>
                <tr>
                    <th class="pe-4">{{ __('architect::architect.import_selected_rows') }}</th>
                    <td><span class="arch-badge bg-primary-600">{{ $this->selectedCount }}</span></td>
                </tr>
                <tr>
                    <th class="pe-4">{{ __('architect::architect.import_selected_valid_rows') }}</th>
                    <td><span class="arch-badge bg-green-600">{{ $validCount }}</span></td>
                </tr>
                <tr>
                    <th class="pe-4">{{ __('architect::architect.import_selected_invalid_rows') }}</th>
                    <td><span class="arch-badge bg-red-600">{{ $invalidCount }}</span></td>
                </tr>
                @if ($duplicateCount > 0)
                    <tr>
                        <th class="pe-4">{{ __('architect::architect.import_duplicates') }}</th>
                        <td>
                            <span class="arch-badge bg-amber-500 text-gray-900 dark:text-white">{{ $duplicateCount }}</span>
                            <small class="text-gray-500 dark:text-gray-400 me-2">
                                ({{ __($skipDuplicates ? 'architect::architect.import_will_be_skipped' : 'architect::architect.import_will_be_imported') }})
                            </small>
                        </td>
                    </tr>
                @endif
                <tr class="border-t border-gray-200 dark:border-white/10">
                    <th class="pe-4 pt-2">{{ __('architect::architect.import_will_be_imported_summary') }}</th>
                    <td class="pt-2">
                        <span class="arch-badge bg-primary-600 text-sm">{{ $importable }}</span>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <p class="text-gray-500 dark:text-gray-400 text-sm mt-4 mb-0">
        <i class="fas fa-info-circle ms-1"></i>
        {{ __('architect::architect.import_reversal_info') }}
    </p>
</div>
