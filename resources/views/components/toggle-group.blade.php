@props(['label', 'name', 'items', 'type' => 'single', 'value' => null, 'required' => false, 'size' => 'md', 'variant' => 'outline', 'disabled' => false])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A toggle group requires a non-empty accessible label.');
    }
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A toggle group requires a field name of letters, digits, dots, hyphens and underscores, starting with a letter.');
    }
    $type = \Entelechy\Architect\Support\Style\LayoutOptions::choice('type', $type, ['single', 'multiple']);
    $size = \Entelechy\Architect\Support\Style\LayoutOptions::choice('size', $size, ['sm', 'md']);
    $variant = \Entelechy\Architect\Support\Style\LayoutOptions::choice('variant', $variant, ['outline', 'plain']);
    foreach (['required' => $required, 'disabled' => $disabled] as $__option => $__flag) {
        if (! is_bool($__flag)) {
            throw new \InvalidArgumentException("A toggle group {$__option} option must be true or false.");
        }
    }
    if (! is_array($items) || ! array_is_list($items) || $items === [] || count($items) > 24) {
        throw new \InvalidArgumentException('A toggle group requires a list of one to 24 items.');
    }
    $__values = [];
    foreach ($items as $__item) {
        if (! is_array($__item) || array_diff(array_keys($__item), ['value', 'label', 'icon', 'disabled']) !== []
            || ! isset($__item['value'], $__item['label']) || ! is_string($__item['value']) || $__item['value'] === ''
            || ! is_string($__item['label']) || trim($__item['label']) === ''
            || in_array($__item['value'], $__values, true)
            || (isset($__item['icon']) && (! is_string($__item['icon']) || preg_match('/^[a-z0-9 _-]{1,60}$/D', $__item['icon']) !== 1))
            || (isset($__item['disabled']) && ! is_bool($__item['disabled']))) {
            throw new \InvalidArgumentException('Each toggle group item needs a unique non-empty string value and label, and may have an icon class and a disabled flag.');
        }
        $__values[] = $__item['value'];
    }
    if ($type === 'single') {
        if ($value !== null && (! is_string($value) || ! in_array($value, $__values, true))) {
            throw new \InvalidArgumentException('A single toggle group value must be one of its item values or null.');
        }
        if ($required && $value === null) {
            $value = collect($items)->first(static fn (array $item): bool => ! ($item['disabled'] ?? false))['value'] ?? null;
        }
    } else {
        $value ??= [];
        if (! is_array($value) || ! array_is_list($value) || array_diff($value, $__values) !== []) {
            throw new \InvalidArgumentException('A multiple toggle group value must be a list of its item values.');
        }
        $value = array_values(array_unique($value));
    }
    $__firstEnabled = collect($items)->search(static fn (array $item): bool => ! ($item['disabled'] ?? false));
    $__options = ['type' => $type, 'value' => $value, 'required' => $required, 'order' => $__values, 'name' => $name];
@endphp
{{-- Each button is a native <button aria-pressed>. Arrow keys, Home and End move focus. Dispatches architect:toggle-group:change { name, type, value }
     and keeps hidden inputs (name, or name[] when multiple). In single mode, pressing the pressed item clears it unless `required`. --}}
<div {{ $attributes->class(['arch-toggle-group']) }} role="group" aria-label="{{ $label }}" data-size="{{ $size }}" data-variant="{{ $variant }}" wire:ignore
     x-data="architectToggleGroup(@js($__options))" x-on:keydown="key($event)">
    @foreach ($items as $__index => $__item)
        <button type="button" class="arch-toggle-group__item" data-toggle-item @disabled($disabled || ($__item['disabled'] ?? false))
                x-bind:aria-pressed="pressed(@js($__item['value'])) ? 'true' : 'false'"
                x-bind:tabindex="tabbable(@js($__item['value']), {{ $__index === $__firstEnabled ? 'true' : 'false' }}) ? 0 : -1"
                x-on:click="press(@js($__item['value']))">
            @if (isset($__item['icon']))<i class="{{ $__item['icon'] }}" aria-hidden="true"></i>@endif
            <span>{{ $__item['label'] }}</span>
        </button>
    @endforeach
    <template x-for="field in fields()" :key="field.name + field.value"><input type="hidden" x-bind:name="field.name" x-bind:value="field.value"></template>
</div>
