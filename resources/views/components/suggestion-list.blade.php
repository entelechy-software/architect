@props(['label', 'name', 'items'])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A suggestion list requires a non-empty accessible label.');
    }
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('A suggestion list requires a name of letters, digits, hyphens and underscores, starting with a letter.');
    }
    if (! is_array($items) || ! array_is_list($items) || $items === [] || count($items) > 12) {
        throw new \InvalidArgumentException('A suggestion list requires one to 12 suggestions.');
    }
    $__items = array_map(static function (mixed $item): array {
        $item = is_string($item) ? ['value' => $item, 'label' => $item] : $item;
        if (! is_array($item) || array_diff(array_keys($item), ['value', 'label']) !== [] || ! isset($item['value'], $item['label'])
            || ! is_string($item['value']) || $item['value'] === '' || ! is_string($item['label']) || trim($item['label']) === '') {
            throw new \InvalidArgumentException('A suggestion is a string or an array with a non-empty value and label.');
        }

        return $item;
    }, $items);
@endphp
{{-- Short prompts to send in one click. Choosing one dispatches architect:suggestion:select { name, value }; what it does is up to the host. --}}
<div {{ $attributes->class(['arch-suggestions']) }} role="group" aria-label="{{ $label }}" x-data>
    @foreach ($__items as $__item)
        <button type="button" class="arch-suggestion" x-on:click="$dispatch('architect:suggestion:select', { name: @js($name), value: @js($__item['value']) })">{{ $__item['label'] }}</button>
    @endforeach
</div>
