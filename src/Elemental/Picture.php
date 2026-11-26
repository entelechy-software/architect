<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/**
 * A responsive, art-directed image: a native <picture> with one <source> per entry and a fallback <img>.
 *
 * Echo it in a Blade view ({{ $picture }}) or call render(). The same markup is available as
 * <x-architect::picture> when it is easier to write inline.
 *
 * The browser picks the first <source> whose media query and type it supports, so list the most specific
 * (smallest breakpoint, newest format) first. With no sources the output is a plain <img>.
 */
final class Picture implements Htmlable
{
    public const LOADING = ['lazy', 'eager'];

    public const DECODING = ['async', 'sync', 'auto'];

    public const PRIORITIES = ['high', 'low', 'auto'];

    /** Attributes the picture manages itself, so they cannot be passed as extra <img> attributes. */
    private const RESERVED = ['src', 'srcset', 'sizes', 'alt', 'width', 'height', 'loading', 'decoding', 'fetchpriority', 'class'];

    /** @var list<array{srcset: string, media: ?string, type: ?string, sizes: ?string, width: ?int, height: ?int}> */
    private array $sources = [];

    private ?string $alt = null;

    private bool $decorative = false;

    private ?string $srcset = null;

    private ?string $sizes = null;

    private ?int $width = null;

    private ?int $height = null;

    private ?string $loading = null;

    private ?string $decoding = null;

    private ?string $priority = null;

    private ?string $fallback = null;

    private ?string $class = null;

    private ?string $pictureClass = null;

    /** @var array<string, string|true> */
    private array $attributes = [];

    private function __construct(private readonly string $src)
    {
        if (trim($src) === '') {
            throw new InvalidArgumentException('A picture needs a fallback image URL (src), an empty string given.');
        }
    }

    public static function make(string $src): self
    {
        return new self($src);
    }

    /** Describes the image for screen readers and as the text shown if it cannot load. Required unless decorative(). */
    public function alt(string $alt): self
    {
        $clone = clone $this;
        $clone->alt = $alt;
        $clone->decorative = false;

        return $clone;
    }

    /** Marks the image as purely decorative: rendered with an empty alt so assistive tech skips it. */
    public function decorative(bool $decorative = true): self
    {
        $clone = clone $this;
        $clone->decorative = $decorative;

        return $clone;
    }

    /**
     * Adds a <source>. $media is a media query such as '(max-width: 640px)' (art direction), $type a MIME type such as
     * 'image/webp' (format negotiation), $sizes the rendered width hint for a width-descriptor $srcset
     * ('/a.jpg 480w, /b.jpg 960w').
     */
    public function source(string $srcset, ?string $media = null, ?string $type = null, ?string $sizes = null, ?int $width = null, ?int $height = null): self
    {
        $srcset = trim($srcset);

        if ($srcset === '') {
            throw new InvalidArgumentException('A picture source needs a non-empty srcset.');
        }

        foreach (['media' => $media, 'sizes' => $sizes] as $name => $value) {
            if ($value !== null && trim($value) === '') {
                throw new InvalidArgumentException("A picture source {$name} must not be an empty string; pass null to omit it.");
            }
        }

        if ($type !== null && preg_match('#^image/[a-z0-9.+-]+$#i', $type) !== 1) {
            throw new InvalidArgumentException("A picture source type must be an image MIME type such as 'image/webp', '{$type}' given.");
        }

        $this->assertDimension($width, 'width');
        $this->assertDimension($height, 'height');

        $clone = clone $this;
        $clone->sources[] = ['srcset' => $srcset, 'media' => $media, 'type' => $type, 'sizes' => $sizes, 'width' => $width, 'height' => $height];

        return $clone;
    }

    /**
     * Adds several sources at once, each an array with a 'srcset' key and optional 'media', 'type', 'sizes',
     * 'width' and 'height' keys. Unknown keys are rejected so a typo is not silently ignored.
     *
     * @param  iterable<mixed>  $sources
     */
    public function sources(iterable $sources): self
    {
        $picture = $this;

        foreach ($sources as $index => $entry) {
            if (! is_array($entry) || ! isset($entry['srcset']) || ! is_string($entry['srcset'])) {
                throw new InvalidArgumentException("Picture source #{$index} must be an array with a string 'srcset'.");
            }

            $unknown = array_diff(array_keys($entry), ['srcset', 'media', 'type', 'sizes', 'width', 'height']);

            if ($unknown !== []) {
                throw new InvalidArgumentException("Picture source #{$index} has unknown keys: ".implode(', ', $unknown).'.');
            }

            $picture = $picture->source(
                $entry['srcset'],
                $entry['media'] ?? null,
                $entry['type'] ?? null,
                $entry['sizes'] ?? null,
                isset($entry['width']) ? (int) $entry['width'] : null,
                isset($entry['height']) ? (int) $entry['height'] : null,
            );
        }

        return $picture;
    }

    /** srcset and sizes for the fallback <img> itself (resolution switching when no art direction is needed). */
    public function responsive(string $srcset, ?string $sizes = null): self
    {
        if (trim($srcset) === '') {
            throw new InvalidArgumentException('responsive() needs a non-empty srcset.');
        }

        $clone = clone $this;
        $clone->srcset = trim($srcset);
        $clone->sizes = $sizes !== null && trim($sizes) !== '' ? trim($sizes) : null;

        return $clone;
    }

    /** The intrinsic size in pixels. Always set it: the browser reserves the space so the page does not jump as images load. */
    public function dimensions(int $width, int $height): self
    {
        $this->assertDimension($width, 'width');
        $this->assertDimension($height, 'height');

        $clone = clone $this;
        $clone->width = $width;
        $clone->height = $height;

        return $clone;
    }

    public function width(int $width): self
    {
        $this->assertDimension($width, 'width');

        $clone = clone $this;
        $clone->width = $width;

        return $clone;
    }

    public function height(int $height): self
    {
        $this->assertDimension($height, 'height');

        $clone = clone $this;
        $clone->height = $height;

        return $clone;
    }

    public function loading(string $loading): self
    {
        return $this->withEnum('loading', $loading, self::LOADING);
    }

    /** Defers loading until the image is near the viewport. Do not use for the image at the top of the page. */
    public function lazy(bool $lazy = true): self
    {
        return $this->loading($lazy ? 'lazy' : 'eager');
    }

    public function decoding(string $decoding): self
    {
        return $this->withEnum('decoding', $decoding, self::DECODING);
    }

    /** The fetchpriority hint: 'high' for the largest above-the-fold image, 'low' for the rest. */
    public function priority(string $priority): self
    {
        return $this->withEnum('priority', $priority, self::PRIORITIES);
    }

    /** Shown instead if the image (or every source) fails to load. Needs the Architect scripts. */
    public function fallback(string $url): self
    {
        if (trim($url) === '') {
            throw new InvalidArgumentException('fallback() needs a non-empty URL.');
        }

        $clone = clone $this;
        $clone->fallback = $url;

        return $clone;
    }

    /** CSS classes for the <img>. */
    public function class(string $class): self
    {
        $clone = clone $this;
        $clone->class = trim($class) === '' ? null : trim($class);

        return $clone;
    }

    /** CSS classes for the surrounding <picture> (only rendered when there are sources). */
    public function pictureClass(string $class): self
    {
        $clone = clone $this;
        $clone->pictureClass = trim($class) === '' ? null : trim($class);

        return $clone;
    }

    /**
     * Extra attributes for the <img> (data-*, id, title, style, aria-*). Event-handler attributes and the ones the
     * picture manages itself are refused. A `true` value renders a bare attribute.
     *
     * @param  array<string, string|int|bool|null>  $attributes
     */
    public function attributes(array $attributes): self
    {
        $clone = clone $this;

        foreach ($attributes as $name => $value) {
            $name = (string) $name;

            if (preg_match('/^[a-zA-Z_:][-a-zA-Z0-9_:.]*$/', $name) !== 1) {
                throw new InvalidArgumentException("'{$name}' is not a valid attribute name.");
            }

            if (str_starts_with(strtolower($name), 'on')) {
                throw new InvalidArgumentException("Event-handler attribute '{$name}' is not allowed on a picture.");
            }

            if (in_array(strtolower($name), self::RESERVED, true)) {
                throw new InvalidArgumentException("'{$name}' is managed by the picture; use its own method instead.");
            }

            if ($value === null || $value === false) {
                unset($clone->attributes[$name]);

                continue;
            }

            $clone->attributes[$name] = $value === true ? true : (string) $value;
        }

        return $clone;
    }

    public function getSrc(): string
    {
        return $this->src;
    }

    /** @return list<array{srcset: string, media: ?string, type: ?string, sizes: ?string, width: ?int, height: ?int}> */
    public function getSources(): array
    {
        return $this->sources;
    }

    public function hasSources(): bool
    {
        return $this->sources !== [];
    }

    public function isDecorative(): bool
    {
        return $this->decorative;
    }

    /** The alt text to render: '' when decorative. Throws if none was given, since an image needs a text alternative. */
    public function getAlt(): string
    {
        if ($this->decorative) {
            return '';
        }

        if ($this->alt === null) {
            throw new InvalidArgumentException("The picture '{$this->src}' needs alt text; call alt('…'), or decorative() if it conveys nothing.");
        }

        return $this->alt;
    }

    public function getSrcset(): ?string
    {
        return $this->srcset;
    }

    public function getSizes(): ?string
    {
        return $this->sizes;
    }

    public function getWidth(): ?int
    {
        return $this->width;
    }

    public function getHeight(): ?int
    {
        return $this->height;
    }

    public function getLoading(): ?string
    {
        return $this->loading;
    }

    public function getDecoding(): ?string
    {
        return $this->decoding;
    }

    public function getPriority(): ?string
    {
        return $this->priority;
    }

    public function getFallback(): ?string
    {
        return $this->fallback;
    }

    public function getClass(): ?string
    {
        return $this->class;
    }

    public function getPictureClass(): ?string
    {
        return $this->pictureClass;
    }

    /** @return array<string, string|true> */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    public function render(): string
    {
        // Checked here, not in the view, so the error is not wrapped in a ViewException.
        $this->getAlt();

        return view('architect::elemental.picture', ['picture' => $this])->render();
    }

    public function toHtml(): string
    {
        return $this->render();
    }

    public function __toString(): string
    {
        return $this->render();
    }

    /** @param list<string> $allowed */
    private function withEnum(string $property, string $value, array $allowed): self
    {
        if (! in_array($value, $allowed, true)) {
            throw new InvalidArgumentException("Picture {$property} must be one of: ".implode(', ', $allowed).". '{$value}' given.");
        }

        $clone = clone $this;
        $clone->{$property} = $value;

        return $clone;
    }

    private function assertDimension(?int $value, string $name): void
    {
        if ($value !== null && $value < 1) {
            throw new InvalidArgumentException("A picture {$name} must be at least 1 pixel, {$value} given.");
        }
    }
}
