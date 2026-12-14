@props(['label', 'name', 'items', 'action' => null, 'submitLabel' => null, 'doneMessage' => null])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A questionnaire requires a non-empty accessible label.');
    }
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A questionnaire requires a name of letters, digits, hyphens and underscores, starting with a letter.');
    }
    if ($action !== null && (! is_string($action) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $action) !== 1)) {
        throw new \InvalidArgumentException('A questionnaire action must be a Livewire method name.');
    }
    foreach (['submitLabel' => $submitLabel, 'doneMessage' => $doneMessage] as $__field => $__text) {
        if ($__text !== null && (! is_string($__text) || trim($__text) === '')) {
            throw new \InvalidArgumentException("A questionnaire {$__field} must be a non-empty string or null.");
        }
    }
    $__items = \Entelechy\Architect\Elemental\QuestionnaireItems::normalise($items);
    $__id = 'arch-q-'.substr(md5($name.json_encode($__items)), 0, 8);
    $__js = [
        'name' => $name, 'action' => $action,
        'items' => array_map(static fn (array $item): array => ['name' => $item['name'], 'type' => $item['type'], 'required' => $item['required'], 'maxLength' => $item['maxLength'], 'choices' => $item['choices']], $__items),
        'messages' => [
            'progress' => __('architect::architect.questionnaire_progress'),
            'choiceRequired' => __('architect::architect.questionnaire_choice_required'),
            'textRequired' => __('architect::architect.questionnaire_text_required'),
            'otherEmpty' => __('architect::architect.questionnaire_other_empty'),
            'tooLong' => __('architect::architect.questionnaire_too_long'),
            'done' => $doneMessage ?? __('architect::architect.questionnaire_done'),
        ],
    ];
@endphp
{{-- Questions one at a time: single choice, multiple choice or text, with an optional "other" answer, skipping of optional questions, progress and
     validation. Choices are native radios and checkboxes; digits 1-9 pick the nth choice while focus is not in a text field. The final step dispatches
     architect:questionnaire:submit { name, answers, skipped }, calls the Livewire `action` with the answers if given, and the answers are also posted by
     hidden inputs. Validation here is for convenience: validate again on the server. --}}
<div {{ $attributes->class(['arch-questionnaire']) }} role="group" aria-label="{{ $label }}" wire:ignore x-data="architectQuestionnaire(@js($__js))" x-on:keydown="shortcut($event)">
    <div x-show="!done">
        <div class="arch-questionnaire__progress">
            <span class="arch-questionnaire__count" x-text="progress"></span>
            <progress max="{{ count($__items) }}" x-bind:value="index + 1" aria-hidden="true"></progress>
        </div>
        @foreach ($__items as $__i => $__q)
            <fieldset class="arch-questionnaire__item" data-question="{{ $__q['name'] }}" x-show="index === {{ $__i }}" x-cloak
                      @if ($__q['description']) aria-describedby="{{ $__id }}-{{ $__q['name'] }}-d" @endif>
                <legend class="arch-questionnaire__prompt">{{ $__q['prompt'] }}@if ($__q['required'])<span class="arch-questionnaire__required" aria-hidden="true"> *</span>@endif</legend>
                @if ($__q['description'])<p class="arch-questionnaire__description" id="{{ $__id }}-{{ $__q['name'] }}-d">{{ $__q['description'] }}</p>@endif
                @if ($__q['type'] === 'text')
                    <textarea class="arch-questionnaire__text" rows="3" aria-label="{{ $__q['prompt'] }}" @if ($__q['placeholder']) placeholder="{{ $__q['placeholder'] }}" @endif
                              @if ($__q['maxLength']) maxlength="{{ $__q['maxLength'] }}" @endif x-model="answers[@js($__q['name'])].text"></textarea>
                @else
                    <div class="arch-questionnaire__choices">
                        @foreach ($__q['choices'] as $__c => $__choice)
                            <label class="arch-questionnaire__choice">
                                @if ($__q['type'] === 'single')
                                    <input type="radio" form="{{ $__id }}-none" name="{{ $__id }}-{{ $__q['name'] }}" value="{{ $__choice['value'] }}" x-model="answers[@js($__q['name'])].choice">
                                @else
                                    <input type="checkbox" form="{{ $__id }}-none" value="{{ $__choice['value'] }}" x-model="answers[@js($__q['name'])].choices">
                                @endif
                                <span class="arch-questionnaire__choice-text">
                                    <span>{{ $__choice['label'] }}</span>
                                    @if ($__choice['description'])<span class="arch-questionnaire__description">{{ $__choice['description'] }}</span>@endif
                                </span>
                                @if ($__c < 9)<kbd class="arch-questionnaire__key" aria-hidden="true">{{ $__c + 1 }}</kbd>@endif
                            </label>
                        @endforeach
                        @if ($__q['other'])
                            <div class="arch-questionnaire__choice arch-questionnaire__choice--other">
                                @if ($__q['type'] === 'single')
                                    <input type="radio" form="{{ $__id }}-none" name="{{ $__id }}-{{ $__q['name'] }}" value="__other__" aria-label="{{ $__q['other']['label'] }}" x-model="answers[@js($__q['name'])].choice">
                                @else
                                    <input type="checkbox" form="{{ $__id }}-none" value="__other__" aria-label="{{ $__q['other']['label'] }}" x-model="answers[@js($__q['name'])].choices">
                                @endif
                                <input type="text" class="arch-questionnaire__other" form="{{ $__id }}-none" aria-label="{{ $__q['other']['label'] }}" placeholder="{{ $__q['other']['placeholder'] ?? $__q['other']['label'] }}"
                                       x-model="answers[@js($__q['name'])].other"
                                       x-on:focus="@if ($__q['type'] === 'single') answers[@js($__q['name'])].choice = OTHER @elseif (true) if (!answers[@js($__q['name'])].choices.includes(OTHER)) answers[@js($__q['name'])].choices.push(OTHER) @endif">
                            </div>
                        @endif
                    </div>
                @endif
                <p class="arch-questionnaire__error" role="alert" x-show="error && index === {{ $__i }}" x-text="error"></p>
            </fieldset>
        @endforeach
        <div class="arch-questionnaire__actions">
            <button type="button" class="arch-button" data-variant="outline" data-color="secondary" x-show="index > 0" x-on:click="previous()">{{ __('architect::architect.questionnaire_previous') }}</button>
            <span class="arch-questionnaire__spacer"></span>
            <button type="button" class="arch-button" data-variant="ghost" x-show="!item.required" x-on:click="skip()">{{ __('architect::architect.questionnaire_skip') }}</button>
            <button type="button" class="arch-button" data-variant="solid" data-color="primary" x-on:click="next()"
                    x-text="last ? @js($submitLabel ?? __('architect::architect.questionnaire_submit')) : @js(__('architect::architect.questionnaire_next'))"></button>
        </div>
    </div>
    <p class="arch-questionnaire__done" x-show="done" x-cloak>{{ $doneMessage ?? __('architect::architect.questionnaire_done') }}</p>
    <template x-for="field in fields()" :key="field.name + field.value"><input type="hidden" x-bind:name="field.name" x-bind:value="field.value"></template>
    <span class="arch-sr-only" role="status" aria-live="polite" x-text="announcement"></span>
</div>
