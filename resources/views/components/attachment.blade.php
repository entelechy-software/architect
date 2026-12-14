@props(['name', 'description' => null, 'state' => 'idle', 'progress' => null, 'size' => 'md', 'orientation' => 'horizontal', 'image' => null, 'imageAlt' => '', 'href' => null, 'linkLabel' => null])
@php
    if (! is_string($name) || trim($name) === '') {
        throw new \InvalidArgumentException('An attachment requires a non-empty name.');
    }
    $state = \Entelechy\Architect\Support\Style\LayoutOptions::choice('state', $state, ['idle', 'uploading', 'processing', 'error', 'done']);
    $size = \Entelechy\Architect\Support\Style\LayoutOptions::choice('size', $size, ['xs', 'sm', 'md']);
    $orientation = \Entelechy\Architect\Support\Style\LayoutOptions::choice('orientation', $orientation, ['horizontal', 'vertical']);
    if ($description !== null && ! is_string($description)) {
        throw new \InvalidArgumentException('An attachment description must be a string or null.');
    }
    if ($progress !== null && (! is_int($progress) || $progress < 0 || $progress > 100 || $state !== 'uploading')) {
        throw new \InvalidArgumentException('Attachment progress is a percentage from 0 to 100 and applies only while uploading.');
    }
    if ($image !== null && ! \Entelechy\Architect\Elemental\SafeUrl::allows($image, true)) {
        throw new \InvalidArgumentException('An attachment image must be a relative, http(s) or image data URL.');
    }
    if ($href !== null && ! \Entelechy\Architect\Elemental\SafeUrl::allows($href)) {
        throw new \InvalidArgumentException('An attachment link must be a relative, http(s), mailto or tel URL.');
    }
    if ($href !== null && (! is_string($linkLabel) || trim($linkLabel) === '')) {
        throw new \InvalidArgumentException('A linked attachment requires a link label describing what opening it does.');
    }
    if (! is_string($imageAlt)) {
        throw new \InvalidArgumentException('An attachment image alt text must be a string.');
    }
    $__status = $description ?? ($state === 'idle' ? null : __('architect::architect.attachment_state_'.$state));
    if ($state === 'uploading' && $progress !== null && $description === null) {
        $__status = __('architect::architect.attachment_state_uploading').' · '.$progress.'%';
    }
    $__busy = in_array($state, ['uploading', 'processing'], true);
@endphp
{{-- The link is a stretched overlay behind the actions, so the actions never trap it and stay separately focusable. --}}
<div {{ $attributes->class(['arch-attachment']) }} data-state="{{ $state }}" data-size="{{ $size }}" data-orientation="{{ $orientation }}" @if ($__busy) aria-busy="true" @endif>
    <div class="arch-attachment__media">
        @if ($image !== null)<img src="{{ $image }}" alt="{{ $imageAlt }}" loading="lazy">@elseif (isset($media)){{ $media }}@else<i class="fas fa-file" aria-hidden="true"></i>@endif
    </div>
    <div class="arch-attachment__content">
        <div class="arch-attachment__title">{{ $name }}</div>
        @if ($__status !== null && $__status !== '')<div class="arch-attachment__description" @if ($state === 'error') role="alert" @endif>{{ $__status }}</div>@endif
        @if ($progress !== null)<progress class="arch-attachment__progress" max="100" value="{{ $progress }}" aria-label="{{ __('architect::architect.attachment_progress', ['name' => $name]) }}"></progress>@endif
    </div>
    @isset($actions)<div class="arch-attachment__actions">{{ $actions }}</div>@endisset
    @if ($href !== null)<a class="arch-attachment__trigger" href="{{ $href }}" aria-label="{{ $linkLabel }}"></a>@endif
</div>
