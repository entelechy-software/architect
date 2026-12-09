@php
    $colors = ['delivered' => 'success', 'failed' => 'danger', 'pending' => 'warning'];
    $statuses = ['delivered' => __('Delivered'), 'failed' => __('Failed'), 'pending' => __('Waiting')];
@endphp
<div class="arch-webhooks" data-arch-webhooks @if ($poll) wire:poll.{{ $poll }}s @endif>
    @if ($message)
        <div class="arch-alert arch-alert-success" role="status" data-webhooks-message>{{ $message }}</div>
    @endif

    <div class="arch-webhooks__filters" role="group" aria-label="{{ __('Filter by status') }}">
        @foreach (['' => __('All'), 'delivered' => __('Delivered'), 'pending' => __('Waiting'), 'failed' => __('Failed')] as $value => $label)
            <button type="button" class="arch-button" data-size="sm" data-variant="{{ $status === $value ? 'solid' : 'outline' }}" data-color="primary" wire:click="$set('status', '{{ $value }}')" data-webhook-filter="{{ $value }}">
                {{ $label }}@if ($value !== '' && isset($counts[$value])) ({{ $counts[$value] }})@endif
            </button>
        @endforeach
    </div>

    @if ($deliveries->isEmpty())
        <p class="arch-webhooks__empty" data-webhooks-empty>{{ __('No webhooks yet.') }}</p>
    @else
        <ul class="arch-webhooks__list">
            @foreach ($deliveries as $delivery)
                <li class="arch-webhooks__item" wire:key="delivery-{{ $delivery->id }}" data-delivery-id="{{ $delivery->id }}" data-delivery-status="{{ $delivery->status }}">
                    <div class="arch-webhooks__head">
                        <span class="arch-badge" data-variant="soft" data-color="{{ $colors[$delivery->status] ?? 'gray' }}">{{ $statuses[$delivery->status] ?? ucfirst($delivery->status) }}</span>
                        <code class="arch-webhooks__event">{{ $delivery->event }}</code>
                        <span class="arch-webhooks__meta">{{ __('to :name (:host)', ['name' => $delivery->endpoint_name, 'host' => $delivery->host]) }}</span>
                        <span class="arch-webhooks__meta">
                            @if ($delivery->response_status) {{ $delivery->response_status }} &middot; @endif
                            {{ trans_choice(':count attempt|:count attempts', $delivery->attempts) }} &middot; {{ $delivery->created_at->locale(\Entelechy\Architect\Support\LocaleFormatter::locale())->diffForHumans() }}
                        </span>
                    </div>
                    @if ($delivery->error)
                        <p class="arch-webhooks__error" data-delivery-error>{{ $delivery->error }}@if ($delivery->next_retry_at && $delivery->status === 'pending') {{ __('Trying again :when.', ['when' => $delivery->next_retry_at->locale(\Entelechy\Architect\Support\LocaleFormatter::locale())->diffForHumans()]) }}@endif</p>
                    @endif
                    <div class="arch-webhooks__actions">
                        <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="primary" wire:click="show({{ $delivery->id }})" data-webhook-action="show">{{ $open === $delivery->id ? __('Hide payload') : __('Show payload') }}</button>
                        <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="primary" wire:click="redeliver({{ $delivery->id }})" data-webhook-action="redeliver">{{ __('Send again') }}</button>
                    </div>
                    @if ($open === $delivery->id)
                        <pre class="arch-webhooks__payload" data-webhook-payload>{{ json_encode($delivery->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                        @if ($delivery->response_excerpt)<pre class="arch-webhooks__payload" data-webhook-response>{{ $delivery->response_excerpt }}</pre>@endif
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($hasMore)
            <button type="button" class="arch-button" data-size="sm" data-variant="outline" data-color="primary" wire:click="more" data-webhook-action="more">{{ __('Show more') }}</button>
        @endif
    @endif
</div>
