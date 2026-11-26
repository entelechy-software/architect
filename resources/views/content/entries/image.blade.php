@php
    /** @var \Entelechy\Architect\Content\Entries\ImageEntry $entry */
    /** @var mixed $record */
    $value = $entry->resolveValue($record);
    $src = ($value === null || $value === '') ? $entry->getFallback() : $value;

    if ($src !== null) {
        $picture = \Entelechy\Architect\Elemental\Picture::make((string) $src)
            ->alt($entry->getLabel())
            ->class('arch-entry__image')
            ->sources($entry->getSources());

        if ($entry->getWidth() !== null) {
            $picture = $picture->width($entry->getWidth());
        }

        if ($entry->getHeight() !== null) {
            $picture = $picture->height($entry->getHeight());
        }

        if ($entry->getLoading() !== null) {
            $picture = $picture->loading($entry->getLoading());
        }

        if ($entry->isRounded()) {
            $picture = $picture->attributes(['data-rounded' => 'true']);
        }
    }
@endphp
<x-architect::entry-wrapper :entry="$entry">
    @if ($src !== null)
        {{ $picture }}
    @else
        <span class="arch-entry__placeholder">—</span>
    @endif
</x-architect::entry-wrapper>
