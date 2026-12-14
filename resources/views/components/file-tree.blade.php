@props(['label', 'items', 'open' => true])
@php
    if (! is_string($label) || trim($label) === '') {
        throw new \InvalidArgumentException('A file tree requires a non-empty accessible label.');
    }
    if (! is_bool($open)) {
        throw new \InvalidArgumentException('A file tree open option must be true or false.');
    }
    $__count = 0;
    $__check = static function (mixed $nodes, int $depth) use (&$__check, &$__count): void {
        if (! is_array($nodes) || ! array_is_list($nodes) || $depth > 8) {
            throw new \InvalidArgumentException('A file tree is a list of nodes nested at most eight levels deep.');
        }
        foreach ($nodes as $node) {
            if (! is_array($node) || array_diff(array_keys($node), ['name', 'status', 'children']) !== [] || ! isset($node['name']) || ! is_string($node['name']) || trim($node['name']) === ''
                || (isset($node['status']) && ! in_array($node['status'], ['added', 'modified', 'deleted'], true))) {
                throw new \InvalidArgumentException('Each file tree node needs a name, and may have a status of added, modified or deleted, and children.');
            }
            if (++$__count > 500) {
                throw new \InvalidArgumentException('A file tree can hold at most 500 nodes.');
            }
            if (isset($node['children'])) {
                $__check($node['children'], $depth + 1);
            }
        }
    };
    $__check($items, 1);
@endphp
{{-- The files an agent touched, as nested folders with an added/modified/deleted state in text as well as colour. --}}
<div {{ $attributes->class(['arch-file-tree']) }} role="group" aria-label="{{ $label }}">
    <ul class="arch-file-tree__list">@include('architect::elemental.file-tree-nodes', ['nodes' => $items, 'open' => $open])</ul>
</div>
