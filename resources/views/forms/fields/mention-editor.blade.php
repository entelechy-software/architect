@php /** @var \Entelechy\Architect\Forms\Fields\MentionEditorField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-mention-editor"
         wire:ignore
         x-data="architectMentionEditor({ wireField: 'formData.{{ $field->getName() }}', mentionableUrl: @js($field->getMentionableUrl()) })">
        <input type="text" class="arch-input" x-ref="input">
    </div>
</x-architect::field-wrapper>
