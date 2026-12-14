@props(['name', 'title', 'description', 'confirmLabel', 'cancelLabel' => null, 'action' => null, 'destructive' => true])
@php
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('An alert dialog requires a name of letters, digits, hyphens and underscores, starting with a letter.');
    }
    foreach (['title' => $title, 'description' => $description, 'confirmLabel' => $confirmLabel] as $__field => $__text) {
        if (! is_string($__text) || trim($__text) === '') {
            throw new \InvalidArgumentException("An alert dialog requires a non-empty {$__field}.");
        }
    }
    if ($cancelLabel !== null && (! is_string($cancelLabel) || trim($cancelLabel) === '')) {
        throw new \InvalidArgumentException('An alert dialog cancel label must be a non-empty string or null.');
    }
    if ($action !== null && (! is_string($action) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $action) !== 1)) {
        throw new \InvalidArgumentException('An alert dialog action must be a Livewire method name.');
    }
    if (! is_bool($destructive)) {
        throw new \InvalidArgumentException('An alert dialog destructive option must be true or false.');
    }
    $__descriptionId = 'arch-alert-dialog-'.$name.'-description';
@endphp
{{-- Open it with $dispatch('architect:modal:open:NAME'). Escape and the buttons close it; clicks outside do not. Focus starts on
     the safe choice (Cancel for a destructive action) and returns to the trigger. Confirm dispatches architect:alert-dialog:confirm
     and runs the Livewire action, if any; authorise the action on the server: this dialog is a confirmation, not a permission check. --}}
<x-architect::modal :name="$name" size="sm" :modal="true" :manage-focus="true" :escape-dismissable="true"
                    :outside-dismissable="false" role="alertdialog" :aria-describedby="$__descriptionId" {{ $attributes->except('class') }}>
    <x-slot:title>{{ $title }}</x-slot:title>
    <p id="{{ $__descriptionId }}" class="arch-alert-dialog__description">{{ $description }}</p>
    <x-slot:footer>
        <div class="arch-alert-dialog__actions">
            <button type="button" class="arch-button" data-variant="outline" data-color="secondary" x-on:click="open = false" @if ($destructive) autofocus @endif>{{ $cancelLabel ?? __('architect::architect.cancel_button') }}</button>
            <button type="button" class="arch-button" data-variant="solid" data-color="{{ $destructive ? 'danger' : 'primary' }}" data-alert-dialog-confirm
                    x-on:click="$dispatch('architect:alert-dialog:confirm', { name: @js($name) }); open = false"
                    @if ($action !== null) wire:click="{{ $action }}" @endif
                    @if (! $destructive) autofocus @endif>{{ $confirmLabel }}</button>
        </div>
    </x-slot:footer>
</x-architect::modal>
