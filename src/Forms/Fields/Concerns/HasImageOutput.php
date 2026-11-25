<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields\Concerns;

use InvalidArgumentException;

/**
 * Output format shared by the fields that produce an image in the browser (cropping, camera capture).
 */
trait HasImageOutput
{
    private string $format = 'jpeg';

    private float $quality = 0.9;

    /** @param  'jpeg'|'png'|'webp'  $format */
    public function format(string $format): static
    {
        if (! in_array($format, ['jpeg', 'png', 'webp'], true)) {
            throw new InvalidArgumentException("Unsupported image format '{$format}'. Use jpeg, png or webp.");
        }

        $clone = clone $this;
        $clone->format = $format;

        return $clone;
    }

    /** Lossy-format quality from 0 to 1 (ignored for png). */
    public function quality(float $quality): static
    {
        $clone = clone $this;
        $clone->quality = max(0.0, min(1.0, $quality));

        return $clone;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function getMimeType(): string
    {
        return 'image/'.$this->format;
    }

    public function getQuality(): float
    {
        return $this->quality;
    }
}
