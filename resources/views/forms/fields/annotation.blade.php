@php /** @var \Entelechy\Architect\Forms\Fields\AnnotationField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-annotation"
         wire:ignore
         x-data="architectAnnotation({ wireField: @js('formData.'.$field->getName()), imageUrl: @js($field->getImageUrl()) })">
        <div class="arch-annotation__toolbar">
            <button type="button" class="arch-button" data-size="sm" data-color="primary" :data-variant="mode === 'point' ? 'solid' : 'outline'" @click="mode = 'point'">{{ __('architect::architect.forms_point') }}</button>
            <button type="button" class="arch-button" data-size="sm" data-color="primary" :data-variant="mode === 'box' ? 'solid' : 'outline'" @click="mode = 'box'">{{ __('architect::architect.forms_box') }}</button>
        </div>

        <div class="arch-annotation__canvas"
             x-ref="canvas"
             :style="imageUrl ? `background-image: url('${imageUrl}')` : ''"
             @mousedown="onMouseDown($event)"
             @mousemove="onMouseMove($event)"
             @mouseup="onMouseUp($event)">
            <template x-for="(a, index) in annotations" :key="index">
                <div class="arch-annotation__mark" :data-type="a.type"
                     :style="a.type === 'box'
                        ? `left:${a.coordinates[0]}%; top:${a.coordinates[1]}%; width:${a.coordinates[2]}%; height:${a.coordinates[3]}%;`
                        : `left:${a.coordinates[0]}%; top:${a.coordinates[1]}%;`">
                </div>
            </template>
            <div class="arch-annotation__draft" x-show="draft" :style="draft ? `left:${draft.x}%; top:${draft.y}%; width:${draft.w}%; height:${draft.h}%;` : ''"></div>
        </div>

        <ul class="arch-annotation__list">
            <template x-for="(a, index) in annotations" :key="index">
                <li class="arch-annotation__list-item">
                    <span class="arch-badge" data-color="primary" data-variant="soft" x-text="a.type"></span>
                    <input type="text" class="arch-input" placeholder="{{ __('architect::architect.forms_label') }}" x-model="a.label" @input="commit()">
                    <button type="button" class="arch-repeater__remove" @click="remove(index)">{{ __('architect::architect.forms_remove') }}</button>
                </li>
            </template>
        </ul>
    </div>
</x-architect::field-wrapper>
