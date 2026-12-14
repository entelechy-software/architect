@props(['name', 'index', 'title', 'url', 'description' => null])
@php
    if (! is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name) !== 1) {
        throw new \InvalidArgumentException('An inline citation requires a name of letters, digits, hyphens and underscores, starting with a letter.');
    }
    if (! is_int($index) || $index < 1 || $index > 999) {
        throw new \InvalidArgumentException('An inline citation index must be an integer from 1 to 999.');
    }
    if (! is_string($title) || trim($title) === '' || ($description !== null && ! is_string($description))) {
        throw new \InvalidArgumentException('An inline citation requires a title, and its description must be a string or null.');
    }
    if (! \Entelechy\Architect\Elemental\SafeUrl::allows($url)) {
        throw new \InvalidArgumentException('An inline citation url must be a relative, http(s), mailto or tel URL.');
    }
@endphp
{{-- A numbered marker in running text. The marker is a link to the source; hovering or focusing it shows the source in a hover card (a popover that opens on hover and focus). --}}
<x-architect::popover :name="'cite-'.$name" open-on="hover" placement="top" :label="$title" :title="$title" :width="280" {{ $attributes->class(['arch-citation']) }}>
    <x-slot:trigger><a class="arch-citation__marker" href="{{ $url }}" rel="noopener noreferrer" aria-label="{{ __('architect::architect.citation_source', ['index' => $index, 'title' => $title]) }}">{{ $index }}</a></x-slot:trigger>
    @if ($description !== null && $description !== '')<span class="arch-citation__description">{{ $description }}</span>@endif
    <span class="arch-citation__url">{{ $url }}</span>
</x-architect::popover>
