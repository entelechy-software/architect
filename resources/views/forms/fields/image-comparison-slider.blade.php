@php /** @var \Entelechy\Architect\Forms\Fields\ImageComparisonSliderField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-image-comparison-slider"
         wire:ignore
         x-data="architectImageComparisonSlider({
            wireField: @js('formData.'.$field->getName()),
            beforeImageUrl: @js($field->getBeforeImageUrl()),
            afterImageUrl: @js($field->getAfterImageUrl()),
            beforeLabel: @js(__('architect::architect.forms_before')),
            afterLabel: @js(__('architect::architect.forms_after')),
            label: @js($field->getLabel()),
            defaultLabel: @js(__('architect::architect.forms_comparison_position')),
         })">
        <div x-ref="slider"></div>
    </div>
</x-architect::field-wrapper>
