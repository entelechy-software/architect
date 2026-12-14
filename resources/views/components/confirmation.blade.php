@props(['name', 'title', 'description' => null, 'state' => 'pending', 'approveLabel' => null, 'denyLabel' => null])
@php
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A confirmation requires a name of letters, digits, hyphens and underscores, starting with a letter.');
    }
    foreach (['title' => $title, 'description' => $description, 'approveLabel' => $approveLabel, 'denyLabel' => $denyLabel] as $__field => $__text) {
        if ($__text !== null && (! is_string($__text) || trim($__text) === '')) {
            throw new \InvalidArgumentException("A confirmation {$__field} must be a non-empty string".($__field === 'title' ? '.' : ' or null.'));
        }
    }
    $state = \Entelechy\Architect\Support\Style\LayoutOptions::choice('state', $state, ['pending', 'approved', 'denied']);
    $__id = 'arch-confirmation-'.$name;
@endphp
{{-- Asks a person to approve or deny an action before it runs. The buttons dispatch architect:confirmation:respond { name, approved }; the host
     records the answer and renders the new `state`. This is presentation: the action must be authorised and enforced on the server. --}}
<div {{ $attributes->class(['arch-confirmation']) }} data-state="{{ $state }}" role="group" aria-labelledby="{{ $__id }}-title" x-data>
    <div class="arch-confirmation__title" id="{{ $__id }}-title">{{ $title }}</div>
    @if ($description !== null)<div class="arch-confirmation__description">{{ $description }}</div>@endif
    @if (trim((string) $slot) !== '')<div class="arch-confirmation__details">{{ $slot }}</div>@endif
    @if ($state === 'pending')
        <div class="arch-confirmation__actions">
            <button type="button" class="arch-button" data-variant="outline" data-color="secondary" data-size="sm" x-on:click="$dispatch('architect:confirmation:respond', { name: @js($name), approved: false })">{{ $denyLabel ?? __('architect::architect.confirmation_deny') }}</button>
            <button type="button" class="arch-button" data-variant="solid" data-color="primary" data-size="sm" x-on:click="$dispatch('architect:confirmation:respond', { name: @js($name), approved: true })">{{ $approveLabel ?? __('architect::architect.confirmation_approve') }}</button>
        </div>
    @else
        <p class="arch-confirmation__result" role="status"><i class="fas {{ $state === 'approved' ? 'fa-check' : 'fa-xmark' }}" aria-hidden="true"></i> {{ __('architect::architect.confirmation_'.$state) }}</p>
    @endif
</div>
