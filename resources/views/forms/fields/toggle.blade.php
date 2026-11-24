@php /** @var \Entelechy\Architect\Forms\Fields\Toggle $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-toggle" x-data="{ on: $wire.entangle('formData.{{ $field->getName() }}') }">
        <div class="arch-toggle__row">
            <button type="button"
                    id="field-{{ $field->getName() }}"
                    class="arch-toggle__switch"
                    role="switch"
                    :aria-checked="on ? 'true' : 'false'"
                    :data-on="on"
                    @click="on = !on">
                <span class="arch-toggle__thumb"></span>
            </button>
            <span class="arch-toggle__label" x-text="on ? @js($field->getOnLabel()) : @js($field->getOffLabel())"></span>
        </div>
    </div>
</x-architect::field-wrapper>
