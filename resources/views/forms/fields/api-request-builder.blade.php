@php /** @var \Entelechy\Architect\Forms\Fields\ApiRequestBuilderField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-api-request-builder">
        <select id="field-{{ $field->getName() }}" class="arch-select" aria-label="{{ __('architect::architect.forms_request_method') }}" wire:model="formData.{{ $field->getName() }}.method">
            @foreach ($field->getMethods() as $method)
                <option value="{{ $method }}">{{ $method }}</option>
            @endforeach
        </select>
        <input type="text" class="arch-input" aria-label="{{ __('architect::architect.forms_url') }}" placeholder="{{ __('architect::architect.forms_url') }}" wire:model="formData.{{ $field->getName() }}.url">
        <textarea class="arch-input arch-input--code" rows="3" aria-label="{{ __('architect::architect.forms_body_json') }}" placeholder="{{ __('architect::architect.forms_body_json') }}" wire:model="formData.{{ $field->getName() }}.body"></textarea>
    </div>
</x-architect::field-wrapper>
