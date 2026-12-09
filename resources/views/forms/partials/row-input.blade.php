@php
    /**
     * One sub-field inside a Repeater / Builder / BlockEditor row, bound to the Alpine row object named by $rowVar.
     * Picks a control matching the sub-field's type so row values keep the type its rules expect
     * (numbers stay numbers, checkboxes stay booleans, multi-selects stay arrays, selects only offer declared options).
     * Repeaters nested inside a row recurse through this partial.
     *
     * @var object $subField
     * @var string $rowVar  Name of the Alpine variable holding the row (defaults to `row`).
     * @var int    $depth   Nesting level, used to give each level's x-for variables distinct names.
     */
    use Entelechy\Architect\Forms\Fields;
    use Illuminate\Support\Js;

    $rowVar   = $rowVar ?? 'row';
    $depth    = $depth ?? 0;
    $name     = method_exists($subField, 'getName') ? $subField->getName() : '';
    $label    = method_exists($subField, 'getLabel') ? $subField->getLabel() : '';
    $model    = $rowVar . '[' . Js::from($name)->toHtml() . ']';
    $required = method_exists($subField, 'isRequired') && $subField->isRequired();
    $maxLen   = method_exists($subField, 'getMaxLength') ? $subField->getMaxLength() : null;
    $hint     = method_exists($subField, 'getPlaceholder') ? $subField->getPlaceholder() : null;
    $noClosure = fn (string $f): mixed => null;
    $options  = method_exists($subField, 'getOptions') ? $subField->getOptions($noClosure) : [];
    if ($subField instanceof Fields\YesNoUnknownField) {
        $options = ['yes' => $subField->getYesLabel(), 'no' => $subField->getNoLabel(), 'unknown' => $subField->getUnknownLabel()];
    }

    $isBoolean = $subField instanceof Fields\CheckboxField || $subField instanceof Fields\Toggle;
    $isNumber  = $subField instanceof Fields\IntegerField
        || $subField instanceof Fields\DecimalField
        || $subField instanceof Fields\CurrencyField
        || $subField instanceof Fields\PercentageField
        || $subField instanceof Fields\NumericStepperField
        || $subField instanceof Fields\Slider
        || $subField instanceof Fields\RatingField
        || $subField instanceof Fields\DurationField;
    $isYesNo   = $subField instanceof Fields\YesNoUnknownField;
    $isSelect  = $subField instanceof Fields\SelectField || $subField instanceof Fields\Radio
        || $subField instanceof Fields\ButtonGroupField || $subField instanceof Fields\SegmentedControlField
        || $isYesNo || ($subField instanceof Fields\ToggleButtons && ! $subField->isMultiple()) || $subField instanceof Fields\TreeSelectField;
    $isMulti   = $subField instanceof Fields\MultiSelectField || ($subField instanceof Fields\ToggleButtons && $subField->isMultiple())
        || $subField instanceof Fields\DualListboxField;
    $isSuggest = $subField instanceof Fields\SuggestTextField;
    $isMention = $subField instanceof Fields\MentionTextField;
    // Rows have no room for a full tree or column picker; a single tree value is offered as a flat select.
    if (($subField instanceof Fields\TreeSelectField && $subField->isMultiple()) || $subField instanceof Fields\PathChoiceField) {
        throw new \InvalidArgumentException(class_basename($subField)." '{$name}' cannot be used inside repeater or builder rows; use a top-level field or a single-value TreeSelectField.");
    }
    if ($subField instanceof Fields\TreeSelectField) {
        $options = [];
        $flatten = function (array $nodes, int $depth = 0) use (&$flatten, &$options, $subField): void {
            foreach ($nodes as $node) {
                $children = is_array($node['children'] ?? null) ? $node['children'] : [];
                if (($node['disabled'] ?? false) === true) {
                    continue;
                }
                if ($children === [] || $subField->areBranchesSelectable()) {
                    $options[(string) $node['key']] = str_repeat('— ', $depth).$node['label'];
                }
                $flatten($children, $depth + 1);
            }
        };
        $flatten($subField->getTree($noClosure));
    }
    $rowBinding = 'x-modelable="value" x-model="'.e($model).'"';
    $isChecks  = $subField instanceof Fields\CheckboxList;
    $isZone    = $subField instanceof Fields\TimezoneField;
    $isTags    = $subField instanceof Fields\TagsInput;
    $isColor   = $subField instanceof Fields\ColorPicker;
    $isArea    = $subField instanceof Fields\TextareaField || $subField instanceof Fields\RichEditor;
    $isNested  = $subField instanceof Fields\Repeater;
    $clip      = (method_exists($subField, 'isCopyBlocked') && $subField->isCopyBlocked($get ?? null) ? ' data-block-copy' : '')
        . (method_exists($subField, 'isPasteBlocked') && $subField->isPasteBlocked($get ?? null) ? ' data-block-paste' : '');
    $isComputed = method_exists($subField, 'isComputed') && $subField->isComputed();
    // A computed DisplayField shows its calculated value; every other computed control is locked for editing.
    $isComputedDisplay = $isComputed && $subField instanceof Fields\DisplayField;
    $isSilent  = $subField instanceof Fields\Hidden || ($subField instanceof Fields\DisplayField && ! $isComputed);
    $lockComputed = $isComputed && ! $isComputedDisplay && ! $isSilent;

    if ($subField instanceof Fields\DateField) {
        $hint ??= 'dd/mm/yyyy';
    } elseif ($subField instanceof Fields\DateTimeField) {
        $hint ??= 'dd/mm/yyyy hh:mm';
    }

    $numberAttrs = [];
    if ($isNumber) {
        $step = method_exists($subField, 'getStep') ? $subField->getStep() : null;
        $whole = $subField instanceof Fields\IntegerField || $subField instanceof Fields\RatingField || $subField instanceof Fields\DurationField;
        $numberAttrs = [
            'min'  => match (true) {
                $subField instanceof Fields\RatingField => 1,
                $subField instanceof Fields\DurationField => 0,
                default => method_exists($subField, 'getMin') ? $subField->getMin() : null,
            },
            'max'  => match (true) {
                $subField instanceof Fields\DurationField => $subField->getMaxMinutes(),
                default => method_exists($subField, 'getMax') ? $subField->getMax() : null,
            },
            'step' => $step ?? ($whole ? 1 : 'any'),
        ];
    }
@endphp
@if ($lockComputed)
    <fieldset disabled class="arch-repeater__sub-field" style="border:0;margin:0;padding:0;min-width:0" data-computed>
@endif
@if ($isSilent)
    {{-- Hidden and display-only fields have no control inside a row; their value is carried by the row data. --}}
@elseif ($isComputedDisplay)
    <div class="arch-repeater__sub-field" data-computed>
        <span class="arch-field__label">{{ $label }}</span>
        <div class="arch-field__control arch-field__static" x-text="{{ $model }} ?? ''"></div>
    </div>
@elseif ($isNested)
    @php
        $inner = 'row' . ($depth + 1);
        $innerIndex = 'index' . ($depth + 1);
    @endphp
    <div class="arch-repeater__sub-field arch-repeater arch-repeater--nested"
         x-data="architectRowRepeater({
            row: {{ $rowVar }},
            key: @js($name),
            minItems: {{ $subField->getMinItems() ?? 'null' }},
            maxItems: {{ $subField->getMaxItems() ?? 'null' }},
            rowDefaults: @js($subField->getRowDefaults()),
            itemLabel: @js($subField->getItemLabel()),
            reorderable: @js($subField->isReorderable()),
            duplicable: @js($subField->isDuplicable()),
         })">
        <span class="arch-field__label">{{ $label }}</span>
        <template x-for="({{ $inner }}, {{ $innerIndex }}) in items" :key="{{ $innerIndex }}">
            <div class="arch-repeater__row" x-on:keydown="onRowKey($event, {{ $innerIndex }})">
                @include('architect::forms.partials.repeater-row-header', ['repeater' => $subField, 'rowVar' => $inner, 'indexVar' => $innerIndex])
                <div class="arch-repeater__row-fields">
                    @foreach ($subField->getStructure() as $nestedSub)
                        @include('architect::forms.partials.row-input', ['subField' => $nestedSub, 'rowVar' => $inner, 'depth' => $depth + 1])
                    @endforeach
                </div>
            </div>
        </template>
        <button type="button" class="arch-button" data-variant="outline" data-color="primary" data-size="sm" :disabled="!canAdd()" @click="add()">
            {{ $subField->getAddButtonLabel() }}
        </button>
    </div>
@elseif ($isSuggest || $isMention)
    <div class="arch-repeater__sub-field" {!! $clip !!}>
        <span class="arch-field__label">{{ $label }}@if ($required)<span class="arch-field__required">*</span>@endif</span>
        @if ($isSuggest)
            @include('architect::forms.partials.suggest-text-control', ['field' => $subField, 'get' => $noClosure, 'controlId' => null, 'valueBinding' => 'null', 'rowBinding' => $rowBinding])
        @else
            @include('architect::forms.partials.mention-text-control', ['field' => $subField, 'controlId' => null, 'valueBinding' => 'null', 'rowBinding' => $rowBinding, 'display' => ''])
        @endif
    </div>
@elseif ($isBoolean)
    <label class="arch-checkbox" {!! $clip !!}>
        <input type="checkbox" class="arch-checkbox__input" x-model="{{ $model }}">
        <span class="arch-field__label">{{ $label }}</span>
    </label>
@elseif ($isChecks)
    <fieldset class="arch-repeater__sub-field" style="border:0;margin:0;padding:0;min-width:0" {!! $clip !!}>
        <legend class="arch-field__label">{{ $label }}</legend>
        @foreach ($options as $optionValue => $optionLabel)
            <label class="arch-checkbox">
                <input type="checkbox" class="arch-checkbox__input" value="{{ $optionValue }}" x-model="{{ $model }}">
                <span>{{ $optionLabel }}</span>
            </label>
        @endforeach
    </fieldset>
@else
    <label class="arch-repeater__sub-field" {!! $clip !!}>
        <span class="arch-field__label">{{ $label }}@if ($required)<span class="arch-field__required">*</span>@endif</span>
        @if ($isSelect)
            <select class="arch-input" x-model="{{ $model }}" @if ($required) aria-required="true" @endif>
                <option value="">{{ __('architect::architect.forms_select_placeholder') }}</option>
                @foreach ($options as $optionValue => $optionLabel)
                    <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
                @endforeach
            </select>
        @elseif ($isMulti)
            <select multiple class="arch-input" x-model="{{ $model }}" @if ($required) aria-required="true" @endif>
                @foreach ($options as $optionValue => $optionLabel)
                    <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
                @endforeach
            </select>
        @elseif ($isZone)
            <select class="arch-input" x-model="{{ $model }}" @if ($required) aria-required="true" @endif>
                <option value="">{{ __('architect::architect.forms_select_placeholder') }}</option>
                @foreach ($subField->getTimezones() as $zone)
                    <option value="{{ $zone }}">{{ $zone }}</option>
                @endforeach
            </select>
        @elseif ($isTags)
            <input type="text" class="arch-input" placeholder="{{ __('architect::architect.forms_comma_separated') }}"
                   :value="({{ $model }} ?? []).join(', ')"
                   @change="{{ $model }} = $event.target.value.split(',').map((t) => t.trim()).filter(Boolean)">
        @elseif ($isColor)
            <input type="color" class="arch-input" x-model="{{ $model }}">
        @elseif ($isArea)
            <textarea class="arch-textarea" rows="{{ method_exists($subField, 'getRows') ? $subField->getRows() : 4 }}" x-model="{{ $model }}"
                      @if ($maxLen) maxlength="{{ $maxLen }}" @endif
                      @if ($hint !== null) placeholder="{{ $hint }}" @endif
                      @if ($required) aria-required="true" @endif></textarea>
        @elseif ($isNumber)
            <input type="number" inputmode="decimal" class="arch-input" x-model.number="{{ $model }}"
                   @foreach ($numberAttrs as $attr => $value) @if ($value !== null) {{ $attr }}="{{ $value }}" @endif @endforeach
                   @if ($hint !== null) placeholder="{{ $hint }}" @endif
                   @if ($required) aria-required="true" @endif>
        @else
            <input type="{{ $subField instanceof Fields\PasswordStrengthField ? 'password' : 'text' }}" class="arch-input" x-model="{{ $model }}"
                   @if ($subField instanceof Fields\OtpField) maxlength="{{ $subField->getLength() }}" inputmode="numeric" autocomplete="one-time-code" @elseif ($maxLen) maxlength="{{ $maxLen }}" @endif
                   @if ($hint !== null) placeholder="{{ $hint }}" @endif
                   @if ($required) aria-required="true" @endif>
        @endif
    </label>
@endif
@if ($lockComputed)
    </fieldset>
@endif
