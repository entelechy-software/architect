@php /** @var \Entelechy\Architect\Forms\Fields\RankingField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div wire:ignore
         x-data="architectRanking({
            wireField: @js('formData.'.$field->getName()),
            options: @js($field->getOptions($get)),
            messages: @js(['moved' => __('architect::architect.forms_item_moved_to_position_position_of_total')]),
         })">
        <ol class="arch-ranking">
            <template x-for="(key, index) in order" :key="key">
                <li class="arch-ranking__item"
                    draggable="true"
                    x-on:dragstart="onDragStart(index, $event)"
                    x-on:dragover="onDragOver($event)"
                    x-on:drop="onDrop(index)"
                    x-on:keydown="onKey(index, $event)"
                    tabindex="0"
                    data-orderable-item
                    :data-key="key"
                    :aria-label="label(key) + ', ' + (index + 1) + ' / ' + order.length"
                    aria-description="{{ __('architect::architect.forms_press_alt_and_the_up_or_down_arrow_key_to_move_this_item') }}">
                    <span class="arch-ranking__handle" aria-hidden="true">::</span>
                    <span x-text="label(key)"></span>
                    <span style="margin-inline-start:auto;display:inline-flex;gap:0.25rem">
                        <button type="button" class="arch-button" data-variant="ghost" data-color="secondary" data-size="sm"
                                :disabled="index === 0" :aria-label="@js(__('architect::architect.forms_move_up')) + ': ' + label(key)"
                                x-on:click="move(index, -1)">&uarr;</button>
                        <button type="button" class="arch-button" data-variant="ghost" data-color="secondary" data-size="sm"
                                :disabled="index === order.length - 1" :aria-label="@js(__('architect::architect.forms_move_down')) + ': ' + label(key)"
                                x-on:click="move(index, 1)">&darr;</button>
                    </span>
                </li>
            </template>
        </ol>
        <span role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap" x-text="status"></span>
    </div>
</x-architect::field-wrapper>
