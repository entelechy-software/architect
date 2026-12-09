@php /** @var \Entelechy\Architect\Forms\Fields\RoleBuilderField $field */ @endphp
@php $id = 'field-' . $field->getName(); @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-role-builder">
        <div class="arch-role-builder__group">
            <label class="arch-role-builder__label" for="{{ $id }}">{{ __('architect::architect.forms_permissions') }}</label>
            <select id="{{ $id }}" class="arch-select" multiple wire:model="formData.{{ $field->getName() }}.permissions" aria-describedby="{{ $id }}-permissions-hint">
                @foreach ($field->getAvailablePermissions() as $permission)
                    <option value="{{ $permission }}">{{ $permission }}</option>
                @endforeach
            </select>
            <span id="{{ $id }}-permissions-hint" class="arch-field__hint">{{ __('architect::architect.forms_hold_ctrl_or_to_select_more_than_one') }}</span>
        </div>
        <div class="arch-role-builder__group">
            <label class="arch-role-builder__label" for="{{ $id }}-inherits">{{ __('architect::architect.forms_inherits_from') }}</label>
            <select id="{{ $id }}-inherits" class="arch-select" wire:model="formData.{{ $field->getName() }}.inherits_from">
                <option value="">{{ __('architect::architect.forms_none') }}</option>
                @foreach ($field->getAvailableRolesToInheritFrom() as $role)
                    <option value="{{ $role }}">{{ $role }}</option>
                @endforeach
            </select>
        </div>
        <div class="arch-role-builder__group">
            <label class="arch-role-builder__label" for="{{ $id }}-scope">{{ __('architect::architect.forms_scope') }}</label>
            <input id="{{ $id }}-scope" type="text" class="arch-input" placeholder="{{ __('architect::architect.forms_scope_optional') }}" wire:model="formData.{{ $field->getName() }}.scope">
        </div>
        <div class="arch-role-builder__group" x-data="architectTagsInput({ wireField: @js('formData.'.$field->getName().'.exceptions') })">
            <label class="arch-role-builder__label" for="{{ $id }}-exceptions">{{ __('architect::architect.forms_exceptions') }}</label>
            <div class="arch-tags-input__tags" wire:ignore>
                <template x-for="(tag, index) in tags" :key="index">
                    <span class="arch-tags-input__tag">
                        <span class="arch-tags-input__tag-label" x-text="tag"></span>
                        <button type="button"
                                class="arch-tags-input__remove"
                                :aria-label="@js(__('architect::architect.forms_remove_tag')) + tag"
                                @click="removeTag(index)">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </span>
                </template>
            </div>
            <input id="{{ $id }}-exceptions"
                   type="text"
                   class="arch-input"
                   x-model="query"
                   @keydown.enter.prevent="addFromQuery()"
                   placeholder="{{ __('architect::architect.forms_add_an_exception') }}">
        </div>
    </div>
</x-architect::field-wrapper>
