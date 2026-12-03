{{-- History panel --}}
@php
    /** @var list<array<string, mixed>> $batches */
@endphp

@if (count($batches) === 0)
    <div class="text-center py-5 text-gray-500 dark:text-gray-400">
        <i class="fas fa-inbox fa-3x mb-3"></i>
        <p class="mb-0">{{ __('architect::architect.import_no_imports') }}</p>
    </div>
@else
    <p class="text-gray-500 dark:text-gray-400 text-sm">
        {{ trans_choice('architect::architect.import_recent_history', count($batches), ['count' => count($batches)]) }}
        {{ __('architect::architect.import_reversal_explanation') }}
    </p>
    <div class="table-responsive">
        <table class="arch-table arch-table-sm">
            <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('architect::architect.import_filename') }}</th>
                    <th>{{ __('architect::architect.import_when') }}</th>
                    <th class="text-right">{{ __('architect::architect.import_imported') }}</th>
                    <th class="text-right">{{ __('architect::architect.import_failed') }}</th>
                    <th>{{ __('architect::architect.import_status') }}</th>
                    <th class="text-right">{{ __('architect::architect.import_action') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($batches as $b)
                    <tr wire:key="batch-{{ $b['id'] }}">
                        <td>#{{ $b['id'] }}</td>
                        <td><span class="truncate inline-block" style="max-width: 200px;">{{ $b['filename'] }}</span></td>
                        <td class="text-sm text-gray-500 dark:text-gray-400">{{ $b['created_at'] }}</td>
                        <td class="text-right">{{ $b['imported_rows'] }}</td>
                        <td class="text-right">{{ $b['failed_rows'] }}</td>
                        <td>
                            @switch($b['status'])
                                @case('complete')
                                    <span class="arch-badge bg-green-600">{{ __('architect::architect.import_complete_status') }}</span>
                                    @break
                                @case('partial')
                                    <span class="arch-badge bg-amber-500 text-gray-900 dark:text-white">{{ __('architect::architect.import_partial_status') }}</span>
                                    @break
                                @case('reversed')
                                    <span class="arch-badge bg-gray-500">{{ __('architect::architect.import_reversed_status') }}</span>
                                    @if (!empty($b['reversed_at']))
                                        <small class="text-gray-500 dark:text-gray-400 block">{{ $b['reversed_at'] }}</small>
                                    @endif
                                    @break
                                @default
                                    <span class="arch-badge bg-gray-100 dark:bg-gray-700/50 text-gray-900 dark:text-white">{{ $b['status'] }}</span>
                            @endswitch
                        </td>
                        <td class="text-right">
                            @if ($b['can_reverse'])
                                <button type="button" class="arch-btn arch-btn-sm arch-btn-outline-danger"
                                    wire:click="reverseBatch({{ $b['id'] }})"
                                    wire:confirm="{{ __('architect::architect.import_reverse_confirm') }}"
                                >
                                    <i class="fas fa-undo ml-1"></i>{{ __('architect::architect.import_reverse_button') }}
                                </button>
                            @elseif ($b['status'] !== 'reversed')
                                <span class="text-gray-500 dark:text-gray-400 text-sm" title="{{ __('architect::architect.import_reversal_expired') }}">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
