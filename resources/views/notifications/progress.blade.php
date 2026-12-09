@php
    /**
     * @var \Illuminate\Support\Collection<int, \Entelechy\Architect\Notifications\Models\ArchitectProgress> $items
     * @var bool $active  Something is running: poll quickly.
     * @var bool $polling Progress is enabled and there is someone to show it to.
     */
    $position = (string) config('architect.progress.position', 'bottom-left');
@endphp
<div class="arch-progress-notifications"
     data-layout="{{ $layout }}"
     @if ($layout === 'tray') data-position="{{ $position }}" @endif
     @if ($polling)
         data-active="{{ $active ? 'true' : 'false' }}"
         x-data="architectProgressTray({ fast: {{ (int) config('architect.progress.poll_interval', 2) }}, idle: {{ (int) config('architect.progress.idle_poll_interval', 15) }} })"
         x-on:architect:progress:poll.window="boost()"
     @endif>
    @foreach ($items as $item)
        @php
            $stale = $item->isStale();
            $state = $item->isFailed() ? 'failed' : ($item->isCompleted() ? 'completed' : ($stale ? 'stalled' : 'running'));
            $percent = $item->percent();
            $title = $item->label ?? $item->key;
            $color = match ($state) { 'failed' => 'danger', 'completed' => 'success', 'stalled' => 'warning', default => 'primary' };
        @endphp
        <div class="arch-progress-item"
             wire:key="progress-{{ $item->id }}"
             data-state="{{ $state }}"
             data-key="{{ $item->key }}"
             @if ($state === 'failed') role="alert" @endif>
            <div class="arch-progress-item__header">
                <span class="arch-progress-item__title">{{ $title }}</span>
                @if ($state !== 'running')
                    <button type="button" class="arch-progress-item__dismiss" wire:click="dismiss({{ $item->id }})" aria-label="{{ __('Dismiss :title', ['title' => $title]) }}">&times;</button>
                @endif
            </div>

            <div class="arch-progress"
                 data-color="{{ $color }}"
                 role="progressbar"
                 aria-label="{{ $title }}"
                 aria-valuemin="0"
                 aria-valuemax="100"
                 @if ($percent !== null) aria-valuenow="{{ $percent }}" aria-valuetext="{{ $percent }}%" @else aria-valuetext="{{ __('In progress') }}" @endif>
                <div class="arch-progress__track">
                    <div class="arch-progress__fill @if ($percent === null && $state === 'running') arch-progress__fill--indeterminate @endif"
                         style="width: {{ $percent ?? ($state === 'running' ? 40 : 100) }}%"></div>
                </div>
            </div>

            <div class="arch-progress-item__meta">
                <span class="arch-progress-item__detail">
                    @if ($state === 'running' && $percent !== null)
                        {{ \Illuminate\Support\Number::format($percent, locale: \Entelechy\Architect\Support\LocaleFormatter::locale()) }}% &middot; {{ \Illuminate\Support\Number::format($item->current, locale: \Entelechy\Architect\Support\LocaleFormatter::locale()) }} / {{ \Illuminate\Support\Number::format((int) $item->total, locale: \Entelechy\Architect\Support\LocaleFormatter::locale()) }}
                    @elseif ($state === 'running')
                        {{ \Illuminate\Support\Number::format($item->current, locale: \Entelechy\Architect\Support\LocaleFormatter::locale()) }} {{ __('so far') }}
                    @elseif ($state === 'stalled')
                        {{ __('No update for a while: the job may have stopped.') }}
                    @endif
                    @if ($item->message)
                        @if ($state === 'running' || $state === 'stalled') &middot; @endif{{ $item->message }}
                    @endif
                </span>
                @if ($state === 'completed' && $item->action_url)
                    <a href="{{ $item->action_url }}" class="arch-progress-item__action">{{ $item->action_label ?? __('Open') }}</a>
                @endif
            </div>

            {{-- Announced once, when the state changes; the bar itself is not a live region so polling does not chatter. --}}
            <span class="arch-progress-item__sr" role="status">
                @if ($state === 'completed'){{ __(':title finished', ['title' => $title]) }}@elseif ($state === 'failed'){{ __(':title failed', ['title' => $title]) }}@elseif ($state === 'stalled'){{ __(':title may have stopped', ['title' => $title]) }}@endif
            </span>
        </div>
    @endforeach

    @if ($layout === 'tray' && $items->filter(fn ($i) => ! $i->isRunning())->count() > 1)
        <button type="button" class="arch-progress-notifications__clear" wire:click="dismissFinished">{{ __('Dismiss all finished') }}</button>
    @endif
</div>
