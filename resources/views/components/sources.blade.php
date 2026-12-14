@props(['items', 'open' => false])
@php
    if (! is_array($items) || ! array_is_list($items) || $items === [] || count($items) > 50) {
        throw new \InvalidArgumentException('Sources require a list of one to 50 items.');
    }
    if (! is_bool($open)) {
        throw new \InvalidArgumentException('A sources open option must be true or false.');
    }
    foreach ($items as $__source) {
        if (! is_array($__source) || array_diff(array_keys($__source), ['title', 'url', 'description']) !== [] || ! isset($__source['title'], $__source['url'])
            || ! is_string($__source['title']) || trim($__source['title']) === '' || ! \Entelechy\Architect\Elemental\SafeUrl::allows($__source['url'])
            || (isset($__source['description']) && ! is_string($__source['description']))) {
            throw new \InvalidArgumentException('Each source needs a title and a safe url, and may have a description.');
        }
    }
@endphp
{{-- The links an answer drew on, behind a count. --}}
<details {{ $attributes->class(['arch-sources']) }} @if ($open) open @endif>
    <summary class="arch-sources__summary"><i class="fas fa-link" aria-hidden="true"></i> {{ trans_choice('architect::architect.sources_count', count($items), ['count' => count($items)]) }}</summary>
    <ol class="arch-sources__list">
        @foreach ($items as $__source)
            <li class="arch-sources__item">
                <a href="{{ $__source['url'] }}" rel="noopener noreferrer">{{ $__source['title'] }}</a>
                @if (! empty($__source['description']))<span class="arch-sources__description">{{ $__source['description'] }}</span>@endif
            </li>
        @endforeach
    </ol>
</details>
