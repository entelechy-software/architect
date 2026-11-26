@php
    /** @var \Entelechy\Architect\Elemental\Picture $picture */
    $imgClasses = trim('arch-picture__img '.($picture->getClass() ?? ''));
@endphp
@if ($picture->hasSources())
<picture @class(['arch-picture', $picture->getPictureClass()])>
    @foreach ($picture->getSources() as $source)
    <source srcset="{{ $source['srcset'] }}"
            @if ($source['media'] !== null) media="{{ $source['media'] }}" @endif
            @if ($source['type'] !== null) type="{{ $source['type'] }}" @endif
            @if ($source['sizes'] !== null) sizes="{{ $source['sizes'] }}" @endif
            @if ($source['width'] !== null) width="{{ $source['width'] }}" @endif
            @if ($source['height'] !== null) height="{{ $source['height'] }}" @endif>
    @endforeach
@endif
<img src="{{ $picture->getSrc() }}"
     alt="{{ $picture->getAlt() }}"
     class="{{ $imgClasses }}"
     @if ($picture->getSrcset() !== null) srcset="{{ $picture->getSrcset() }}" @endif
     @if ($picture->getSizes() !== null) sizes="{{ $picture->getSizes() }}" @endif
     @if ($picture->getWidth() !== null) width="{{ $picture->getWidth() }}" @endif
     @if ($picture->getHeight() !== null) height="{{ $picture->getHeight() }}" @endif
     @if ($picture->getLoading() !== null) loading="{{ $picture->getLoading() }}" @endif
     @if ($picture->getDecoding() !== null) decoding="{{ $picture->getDecoding() }}" @endif
     @if ($picture->getPriority() !== null) fetchpriority="{{ $picture->getPriority() }}" @endif
     @if ($picture->getFallback() !== null) x-data="architectPicture({ fallback: @js($picture->getFallback()) })" @endif
     @foreach ($picture->getAttributes() as $attribute => $value) {{ $attribute }}@if ($value !== true)="{{ $value }}"@endif @endforeach>
@if ($picture->hasSources())
</picture>
@endif
