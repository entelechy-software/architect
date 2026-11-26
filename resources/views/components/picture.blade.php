@props([
    'src',
    'alt' => null,
    'sources' => [],
    'decorative' => false,
    'srcset' => null,
    'sizes' => null,
    'width' => null,
    'height' => null,
    'loading' => null,
    'decoding' => null,
    'priority' => null,
    'fallback' => null,
    'pictureClass' => null,
])

{{--
    A responsive <picture>. Extra attributes (class, id, data-*, aria-*) land on the <img>.

    <x-architect::picture src="/img/hero.jpg" alt="Dashboard overview" :width="1200" :height="630" loading="lazy"
        :sources="[
            ['srcset' => '/img/hero-mobile.webp', 'media' => '(max-width: 640px)', 'type' => 'image/webp'],
            ['srcset' => '/img/hero.webp', 'type' => 'image/webp'],
        ]" />
--}}
@php
    $pictureModel = \Entelechy\Architect\Elemental\Picture::make($src)->sources($sources);

    if ($alt !== null) {
        $pictureModel = $pictureModel->alt($alt);
    }

    $pictureModel = $pictureModel->decorative((bool) $decorative && $alt === null);

    if ($srcset !== null) {
        $pictureModel = $pictureModel->responsive($srcset, $sizes);
    }

    if ($width !== null) {
        $pictureModel = $pictureModel->width((int) $width);
    }

    if ($height !== null) {
        $pictureModel = $pictureModel->height((int) $height);
    }

    foreach ([
        'loading' => $loading,
        'decoding' => $decoding,
        'priority' => $priority,
        'fallback' => $fallback,
        'pictureClass' => $pictureClass,
    ] as $method => $value) {
        if ($value !== null) {
            $pictureModel = $pictureModel->{$method}($value);
        }
    }

    $classes = $attributes->get('class');

    if ($classes !== null) {
        $pictureModel = $pictureModel->class($classes);
    }

    $extra = collect($attributes->except('class')->getAttributes())->map(fn ($v) => $v === '' ? true : $v)->all();

    if ($extra !== []) {
        $pictureModel = $pictureModel->attributes($extra);
    }
@endphp
@include('architect::elemental.picture', ['picture' => $pictureModel])
