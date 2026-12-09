{{--
    Recursive dispatcher for anything implementing StructureItem:
    Section, Grid, Fieldset, or a concrete Forms\Fields\* field.

    Variables:
        $item  Entelechy\Architect\Forms\Contracts\StructureItem
        $get   Closure(string): mixed — resolves the current value of any
               field by name, used to evaluate hidden()/disabled() conditions.
--}}
@if ($item instanceof \Entelechy\Architect\Forms\Section)
    @include('architect::forms.section', ['section' => $item, 'get' => $get])
@elseif ($item instanceof \Entelechy\Architect\Forms\Grid)
    @include('architect::forms.grid', ['grid' => $item, 'get' => $get])
@elseif ($item instanceof \Entelechy\Architect\Forms\Fields\Fieldset)
    @include('architect::forms.fields.fieldset', ['field' => $item, 'get' => $get])
@elseif (! ($item instanceof \Entelechy\Architect\Forms\Contracts\ArchitectField) || (! $item->isHidden($get) && ! \Entelechy\Architect\Forms\FieldAccess::isDenied($item)))
    @php
        $__viewData = method_exists($item, 'getViewData') ? $item->getViewData() : [];
        $__disabled = $item instanceof \Entelechy\Architect\Forms\Contracts\ArchitectField
            && ($item->isDisabled($get) || (method_exists($item, 'isComputed') && $item->isComputed() && ! $item instanceof \Entelechy\Architect\Forms\Fields\DisplayField));
        // Read by the delegated clipboard guards in architectForms.js (see blockCopy()/blockPaste()).
        $__clipboard = (method_exists($item, 'isCopyBlocked') && $item->isCopyBlocked($get) ? ' data-block-copy' : '')
            . (method_exists($item, 'isPasteBlocked') && $item->isPasteBlocked($get) ? ' data-block-paste' : '');
    @endphp
    @if ($__disabled)
        {{-- A disabled fieldset natively disables every descendant control (no focus, no typing, skipped by
             form submission) while keeping it announced as "dimmed". Controls built from tabindex'd divs are
             not covered by that, so they are taken out of the tab order and flagged explicitly. --}}
        <fieldset disabled aria-disabled="true" data-disabled="true" {!! $__clipboard !!}
                  style="border:0;margin:0;padding:0;min-width:0;pointer-events:none"
                  x-data
                  x-init="$el.querySelectorAll('[tabindex]:not([data-keep-focusable])').forEach(e => { e.tabIndex = -1; e.setAttribute('aria-disabled', 'true') })">
            @include($item->getViewName(), array_merge(['field' => $item, 'get' => $get], $__viewData))
        </fieldset>
    @elseif ($item instanceof \Entelechy\Architect\Forms\Fields\Field && $item->isReadOnly($get))
        {{-- Text values stay focusable and readable; other controls are disabled. The server reverts any change. --}}
        <div data-readonly="true" {!! $__clipboard !!} x-data="architectReadOnly">
            @include($item->getViewName(), array_merge(['field' => $item, 'get' => $get], $__viewData))
        </div>
    @else
        <div {!! $__clipboard !!}>
            @include($item->getViewName(), array_merge(['field' => $item, 'get' => $get], $__viewData))
        </div>
    @endif
@endif
