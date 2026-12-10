@php /** @var \Entelechy\Architect\Forms\Fields\RichEditor $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-rich-editor"
         x-data="architectRichEditor({
            wireField: @js('formData.'.$field->getName()),
            controlId: @js('field-'.$field->getName()),
            label: @js($field->getLabel() ?: __('architect::architect.forms_rich_text')),
            toolbar: @js($field->getToolbar()),
            labels: @js([
                'bold' => __('architect::architect.forms_rich_editor_bold'),
                'italic' => __('architect::architect.forms_rich_editor_italic'),
                'bulletList' => __('architect::architect.forms_rich_editor_bullet_list'),
                'orderedList' => __('architect::architect.forms_rich_editor_numbered_list'),
                'blockquote' => __('architect::architect.forms_rich_editor_quote'),
                'codeBlock' => __('architect::architect.forms_rich_editor_code'),
                'link' => __('architect::architect.forms_rich_editor_link'),
                'image' => __('architect::architect.forms_rich_editor_image'),
                'urlPrompt' => __('architect::architect.forms_url'),
                'imageUrlPrompt' => __('architect::architect.forms_image_url'),
            ]),
         })"
         wire:ignore>
        <div class="arch-rich-editor__toolbar" x-ref="toolbar"></div>
        <div class="arch-rich-editor__content" x-ref="editor"></div>
    </div>
</x-architect::field-wrapper>
