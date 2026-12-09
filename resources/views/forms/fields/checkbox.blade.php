@php /** @var \Entelechy\Architect\Forms\Fields\CheckboxField $field */ @endphp
<div class="arch-field" data-type="checkbox">
    @php $popover = $field->getPopover(); @endphp
    @if ($popover)<div class="arch-field__label-row">@endif
    <label class="arch-checkbox" for="field-{{ $field->getName() }}">
        <input type="checkbox"
               id="field-{{ $field->getName() }}"
               class="arch-checkbox__input"
               @include('architect::forms.partials.field-accessibility', ['field' => $field])
               wire:model="formData.{{ $field->getName() }}">
        <span class="arch-checkbox__label">{{ $field->getLabel() }}</span>
    </label>
    @if ($popover){{ $popover }}</div>@endif

    @include('architect::forms.partials.consent-note', ['field' => $field])

    @if ($field->getHint() !== null)
        <div id="field-{{ $field->getName() }}-hint" class="arch-field__hint">{{ $field->getHint() }}</div>
    @endif

    @error('formData.' . $field->getName())
        <div id="field-{{ $field->getName() }}-error" class="arch-field__error" role="alert">{{ $message }}</div>
    @enderror
</div>
