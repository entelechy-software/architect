<?php

declare(strict_types=1);

namespace Entelechy\Architect\Content\Entries;

/**
 * Renders the resolved value as an <img> (e.g. an avatar or attachment URL).
 *
 * Usage:
 *   ImageEntry::make('avatar_url')->width(48)->height(48)->rounded()->fallback('/img/no-avatar.png')
 *
 * For a responsive <picture> (art direction, WebP with a JPEG fallback) add sources, and lazy() to defer loading:
 *   ImageEntry::make('cover')->sources([['srcset' => '/img/c.webp', 'type' => 'image/webp']])->lazy()
 */
class ImageEntry extends Entry
{
    protected ?int $width = null;

    protected ?int $height = null;

    protected bool $rounded = false;

    protected ?string $fallback = null;

    /** @var list<array<string, mixed>> */
    protected array $sources = [];

    protected ?string $loading = null;

    public function width(int $width): static
    {
        $clone = clone $this;
        $clone->width = $width;

        return $clone;
    }

    public function height(int $height): static
    {
        $clone = clone $this;
        $clone->height = $height;

        return $clone;
    }

    public function rounded(bool $condition = true): static
    {
        $clone = clone $this;
        $clone->rounded = $condition;

        return $clone;
    }

    public function fallback(string $url): static
    {
        $clone = clone $this;
        $clone->fallback = $url;

        return $clone;
    }

    /**
     * Renders a <picture> with these sources ahead of the fallback <img>. Each is an array with 'srcset' and optional
     * 'media', 'type' and 'sizes' (see Elemental\Picture::sources()). The resolved value stays the <img> URL.
     *
     * @param  list<array<string, mixed>>  $sources
     */
    public function sources(array $sources): static
    {
        $clone = clone $this;
        $clone->sources = $sources;

        return $clone;
    }

    /** Defers loading the image until it is near the viewport (or `false` to load it immediately). */
    public function lazy(bool $lazy = true): static
    {
        $clone = clone $this;
        $clone->loading = $lazy ? 'lazy' : 'eager';

        return $clone;
    }

    /** @return list<array<string, mixed>> */
    public function getSources(): array
    {
        return $this->sources;
    }

    public function getLoading(): ?string
    {
        return $this->loading;
    }

    public function getWidth(): ?int
    {
        return $this->width;
    }

    public function getHeight(): ?int
    {
        return $this->height;
    }

    public function isRounded(): bool
    {
        return $this->rounded;
    }

    public function getFallback(): ?string
    {
        return $this->fallback;
    }

    public function getViewName(): string
    {
        return 'architect::content.entries.image';
    }
}
