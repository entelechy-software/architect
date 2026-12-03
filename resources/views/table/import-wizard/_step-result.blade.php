{{-- Step 4: Result --}}
<div class="text-center py-4">
    @if ($lastFailed === 0)
        <i class="fas fa-check-circle fa-4x text-green-600 dark:text-green-400 mb-3"></i>
        <h4>{{ __('architect::architect.import_complete') }}</h4>
    @else
        <i class="fas fa-exclamation-circle fa-4x text-amber-600 dark:text-amber-400 mb-3"></i>
        <h4>{{ __('architect::architect.import_completed_with_errors') }}</h4>
    @endif

    <div class="inline-block text-start mt-3">
        <table class="arch-table arch-table-sm arch-table-borderless mb-0">
            <tbody>
                <tr>
                    <th class="pe-4">{{ __('architect::architect.import_batch_id') }}</th>
                    <td>#{{ $lastBatchId }}</td>
                </tr>
                <tr>
                    <th class="pe-4">{{ __('architect::architect.import_imported') }}</th>
                    <td><span class="arch-badge bg-green-600">{{ $lastImported }}</span></td>
                </tr>
                @if ($lastFailed > 0)
                    <tr>
                        <th class="pe-4">{{ __('architect::architect.import_failed') }}</th>
                        <td><span class="arch-badge bg-red-600">{{ $lastFailed }}</span></td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
</div>
