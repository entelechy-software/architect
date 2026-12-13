@php
/**
 * @var \Entelechy\Architect\Actions\Contracts\ArchitectAction|null $action
 * @var array<int, mixed> $structure
 * @var \Entelechy\Architect\Actions\Livewire\ActionEngine $this
 */
$dialogId = 'architect-action-'.$this->getId();
@endphp

{{--
    Livewire requires exactly one root element per component render, so
    everything below is wrapped in this div — none of the panels are
    visible simultaneously, but the wrapper must always be present even
    when no action is active.

    The three slide-over panels are conditionally present in the DOM
    based on server-side $openPanel state (set by triggerAction()), so
    they don't need the standalone <x-architect::slide-over> component's
    own client-side x-show toggle — Livewire's morph already adds/removes
    the whole block.
--}}
<div class="arch-action-engine">
{{-- Reusable-class form panel (CreateAction/EditAction ->formClass()) --}}
@if ($openPanel === 'form-class' && $action !== null && method_exists($action, 'getFormClass') && $action->getFormClass() !== null)
    <dialog
        class="arch-slide-over"
        data-width="md"
        x-data="architectDialog(true, true)"
        x-init="show()"
        x-ref="dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="{{ $dialogId }}-form-class-title"
        x-on:cancel.prevent="$wire.closePanel()"
        x-on:keydown.escape.stop.prevent="$wire.closePanel()"
    >
        <div class="arch-slide-over-header">
            <span id="{{ $dialogId }}-form-class-title" class="arch-slide-over-title">{{ $action->getLabel() }}</span>
        </div>
        <div class="arch-slide-over-body">
            @if ($this->formClassIsWizard($action->getFormClass()))
                <livewire:architect-wizard-engine
                    :definition-class="$action->getFormClass()"
                    :key="'action-wizard-'.$activeActionClass.'-'.($activeRecordId ?? 'new')"
                />
            @else
                <livewire:architect-form-engine
                    :definition-class="$action->getFormClass()"
                    :context="['recordId' => $activeRecordId]"
                    :key="'action-form-'.$activeActionClass.'-'.($activeRecordId ?? 'new')"
                />
            @endif
        </div>
    </dialog>
@endif

{{-- Inline-structure form panel (CreateAction/EditAction ->form([...])) --}}
@if ($openPanel === 'inline-form' && $action !== null)
    <dialog
        class="arch-slide-over"
        data-width="md"
        x-data="architectDialog(true, true)"
        x-init="show()"
        x-ref="dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="{{ $dialogId }}-inline-form-title"
        x-on:cancel.prevent="$wire.closePanel()"
        x-on:keydown.escape.stop.prevent="$wire.closePanel()"
    >
        <div class="arch-slide-over-header">
            <span id="{{ $dialogId }}-inline-form-title" class="arch-slide-over-title">{{ $action->getLabel() }}</span>
        </div>
        <form wire:submit.prevent="submitInlineForm">
            <div class="arch-slide-over-body">
                @foreach ($structure as $item)
                    @include('architect::forms.partials.structure-item', ['item' => $item])
                @endforeach
            </div>
            <div class="arch-slide-over-footer">
                <button type="button" class="arch-button" data-variant="ghost" data-color="secondary" wire:click="closePanel">
                    {{ __('Cancel') }}
                </button>
                <button type="submit" class="arch-button" data-variant="solid" data-color="{{ $action->getColor() }}" wire:loading.attr="disabled" wire:target="submitInlineForm">
                    <span wire:loading.remove wire:target="submitInlineForm">{{ $action->getLabel() }}</span>
                    <span wire:loading wire:target="submitInlineForm">{{ __('Saving…') }}</span>
                </button>
            </div>
        </form>
    </dialog>
@endif

{{-- Read-only content panel (ViewAction ->contentClass()) --}}
@if ($openPanel === 'content-class' && $action !== null && method_exists($action, 'getContentClass') && $action->getContentClass() !== null)
    <dialog
        class="arch-slide-over"
        data-width="md"
        x-data="architectDialog(true, true)"
        x-init="show()"
        x-ref="dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="{{ $dialogId }}-content-title"
        x-on:cancel.prevent="$wire.closePanel()"
        x-on:keydown.escape.stop.prevent="$wire.closePanel()"
    >
        <div class="arch-slide-over-header">
            <span id="{{ $dialogId }}-content-title" class="arch-slide-over-title">{{ $action->getLabel() }}</span>
        </div>
        <div class="arch-slide-over-body">
            <livewire:architect-content-engine
                :definition-class="$action->getContentClass()"
                :key="'action-content-'.$activeActionClass.'-'.($activeRecordId ?? 'new')"
            />
        </div>
        <div class="arch-slide-over-footer">
            <button type="button" class="arch-button" data-variant="ghost" data-color="secondary" wire:click="closePanel">
                {{ __('Close') }}
            </button>
        </div>
    </dialog>
@endif

{{-- Confirmation dialog --}}
@if ($showConfirmation && $action !== null)
    <dialog
        class="arch-modal__panel"
        data-size="sm"
        x-data="architectDialog(true, true)"
        x-init="show()"
        x-ref="dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="{{ $dialogId }}-confirmation-title"
        aria-describedby="{{ $dialogId }}-confirmation-description"
        x-on:cancel.prevent="$wire.cancelConfirmation()"
        x-on:keydown.escape.stop.prevent="$wire.cancelConfirmation()"
    >
        <div class="arch-card-header">
            <h3 id="{{ $dialogId }}-confirmation-title" class="arch-card-title">{{ $action->getConfirmationTitle() }}</h3>
        </div>
        <div class="arch-card-body">
            <p id="{{ $dialogId }}-confirmation-description">{{ $action->getConfirmationMessage() }}</p>
        </div>
        <div class="arch-card-footer flex items-center justify-end gap-2">
            <button
                type="button"
                class="arch-button"
                data-variant="ghost"
                data-color="secondary"
                wire:click="cancelConfirmation"
                autofocus
            >
                {{ __('Cancel') }}
            </button>
            <button
                type="button"
                class="arch-button"
                data-variant="solid"
                data-color="{{ $action->isDestructive() ? 'danger' : $action->getColor() }}"
                wire:click="confirmAndRun"
                wire:loading.attr="disabled"
            >
                <span wire:loading.remove wire:target="confirmAndRun">{{ $action->getLabel() }}</span>
                <span wire:loading wire:target="confirmAndRun">{{ __('Running…') }}</span>
            </button>
        </div>
    </dialog>
@endif
</div>
