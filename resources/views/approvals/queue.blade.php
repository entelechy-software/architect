@php
    /** @var \Entelechy\Architect\Table\ArchitectTableDefinition $definition */
    $verbs = [
        'create' => __('New record'),
        'update' => __('Change'),
        'delete' => __('Delete'),
        'archive' => __('Archive'),
        'restore' => __('Restore'),
    ];
    $statuses = [
        'approved' => __('Approved'),
        'rejected' => __('Rejected'),
        'cancelled' => __('Cancelled'),
    ];
@endphp
<div class="arch-approvals {{ ($message || $error || $pending->isNotEmpty() || $recent->isNotEmpty()) ? 'arch-approvals--filled' : '' }}" data-arch-approvals="{{ md5($definitionClass) }}">
    @if ($message)
        <div class="arch-alert arch-alert-success" role="status" data-approvals-message>{{ $message }}</div>
    @endif
    @if ($error)
        <div class="arch-alert arch-alert-danger" role="alert" data-approvals-error>{{ $error }}</div>
    @endif

    @if ($pending->isNotEmpty())
        <section class="arch-approvals__section" aria-label="{{ __('Waiting for approval') }}">
            <h4 class="arch-approvals__title">{{ __('Waiting for approval') }} <span class="arch-badge" data-variant="soft" data-color="warning" data-approvals-count>{{ $pending->count() }}</span></h4>
            <ul class="arch-approvals__list">
                @foreach ($pending as $item)
                    @php $request = $item['request']; @endphp
                    <li class="arch-approvals__item" wire:key="approval-{{ $request->id }}" data-approval-id="{{ $request->id }}" data-approval-kind="{{ $request->action }}">
                        <div class="arch-approvals__head">
                            <span class="arch-badge" data-variant="outline" data-color="primary">{{ $verbs[$request->action] ?? $request->action }}</span>
                            <strong>{{ $request->record_label ?? __('Record') }}</strong>
                            <span class="arch-approvals__meta">{{ __('asked by :who, :when', ['who' => $request->requested_by_label ?? __('someone'), 'when' => $request->created_at->locale(\Entelechy\Architect\Support\LocaleFormatter::locale())->diffForHumans()]) }}</span>
                        </div>

                        @if ($request->reason)
                            <p class="arch-approvals__reason">{{ $request->reason }}</p>
                        @endif

                        @if ($item['changes'] !== [])
                            <table class="arch-approvals__changes">
                                <tbody>
                                    @foreach ($item['changes'] as $change)
                                        <tr>
                                            <th scope="row">{{ $change['field'] }}</th>
                                            <td>@if ($change['from'] !== '')<span class="arch-approvals__from">{{ $change['from'] }}</span> &rarr; @endif<span class="arch-approvals__to">{{ $change['to'] }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif

                        @if ($rejecting === $request->id)
                            <div class="arch-approvals__reject">
                                <label class="arch-field__label" for="approval-note-{{ $request->id }}">{{ $needsReason ? __('Why is it being rejected?') : __('Reason (optional)') }}</label>
                                <textarea id="approval-note-{{ $request->id }}" class="arch-input" rows="2" wire:model="note" data-approval-note></textarea>
                                <div class="arch-approvals__actions">
                                    <button type="button" class="arch-button" data-size="sm" data-variant="solid" data-color="danger" wire:click="reject" data-approval-action="confirm-reject">{{ __('Reject') }}</button>
                                    <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="primary" wire:click="cancelReject">{{ __('Back') }}</button>
                                </div>
                            </div>
                        @else
                            <div class="arch-approvals__actions">
                                @if ($item['canApprove'])
                                    <button type="button" class="arch-button" data-size="sm" data-variant="solid" data-color="success" wire:click="approve({{ $request->id }})" wire:loading.attr="disabled" data-approval-action="approve">{{ __('Approve') }}</button>
                                @endif
                                @if ($item['canReject'])
                                    <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="primary" wire:click="startReject({{ $request->id }})" data-approval-action="reject">{{ __('Reject') }}</button>
                                @endif
                                @if ($item['canCancel'])
                                    <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="primary" wire:click="cancel({{ $request->id }})" wire:confirm="{{ __('Withdraw this request?') }}" data-approval-action="cancel">{{ __('Cancel request') }}</button>
                                @endif
                                @if (! $item['canApprove'] && $isApprover && $item['why'])
                                    <span class="arch-approvals__why" data-approval-why>{{ $item['why'] }}</span>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($recent->isNotEmpty())
        <section class="arch-approvals__section" aria-label="{{ __('Recent decisions') }}">
            <h4 class="arch-approvals__title">{{ __('Recent decisions') }}</h4>
            <ul class="arch-approvals__list arch-approvals__list--recent">
                @foreach ($recent as $request)
                    <li class="arch-approvals__item" wire:key="decided-{{ $request->id }}" data-approval-status="{{ $request->status }}">
                        <span class="arch-badge" data-variant="soft" data-color="{{ ['approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'gray'][$request->status] ?? 'gray' }}">{{ $statuses[$request->status] ?? ucfirst($request->status) }}</span>
                        {{ $verbs[$request->action] ?? $request->action }}: <strong>{{ $request->record_label ?? __('Record') }}</strong>
                        <span class="arch-approvals__meta">{{ __('asked by :who; :status by :by, :when', ['who' => $request->requested_by_label ?? __('someone'), 'status' => $statuses[$request->status] ?? ucfirst($request->status), 'by' => $request->decided_by_label ?? __('someone'), 'when' => $request->decided_at?->locale(\Entelechy\Architect\Support\LocaleFormatter::locale())->diffForHumans()]) }}</span>
                        @if ($request->decision_note)<span class="arch-approvals__note">&ldquo;{{ $request->decision_note }}&rdquo;</span>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
