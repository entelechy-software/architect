@php /** @var \Entelechy\Architect\Forms\Fields\MentionEditorField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-mention-editor"
         wire:ignore
         x-data="architectMentionEditor({ wireField: @js('formData.'.$field->getName()), mentionableUrl: @js($field->getMentionableUrl()) })">
        <input id="field-{{ $field->getName() }}" type="text" class="arch-input" x-ref="input" @include('architect::forms.partials.field-accessibility', ['field' => $field])>
    </div>
</x-architect::field-wrapper>
