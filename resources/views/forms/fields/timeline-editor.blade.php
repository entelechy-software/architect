@php /** @var \Entelechy\Architect\Forms\Fields\TimelineEditorField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-timeline-editor"
         wire:ignore
         x-data="architectTimelineEditor({
            wireField: @js('formData.'.$field->getName()),
            totalDuration: {{ $field->getTotalDuration() }},
            labels: @js([
                'addSegment' => __('architect::architect.forms_add_segment'),
                'newSegment' => __('architect::architect.forms_new_segment'),
                'segmentLabel' => __('architect::architect.forms_segment_label_from_start_to_end_seconds'),
                'instructions' => __('architect::architect.forms_timeline_segment_keyboard_instructions'),
                'label' => __('architect::architect.forms_segment_label'),
                'removeSegment' => __('architect::architect.forms_remove_segment'),
            ]),
         })">
        <div class="arch-timeline-editor__track" x-ref="track"></div>
    </div>
</x-architect::field-wrapper>
