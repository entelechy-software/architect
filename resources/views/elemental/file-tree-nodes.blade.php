@foreach ($nodes as $__node)
    @if (isset($__node['children']))
        <li><details class="arch-file-tree__folder" @if ($open) open @endif>
            <summary class="arch-file-tree__row"><i class="fas fa-folder arch-file-tree__icon" aria-hidden="true"></i><span class="arch-file-tree__name">{{ $__node['name'] }}</span></summary>
            <ul class="arch-file-tree__list">@include('architect::elemental.file-tree-nodes', ['nodes' => $__node['children'], 'open' => $open])</ul>
        </details></li>
    @else
        <li class="arch-file-tree__row" @if (isset($__node['status'])) data-status="{{ $__node['status'] }}" @endif>
            <i class="far fa-file arch-file-tree__icon" aria-hidden="true"></i><span class="arch-file-tree__name">{{ $__node['name'] }}</span>
            @if (isset($__node['status']))<span class="arch-file-tree__status">{{ __('architect::architect.file_tree_'.$__node['status']) }}</span>@endif
        </li>
    @endif
@endforeach
