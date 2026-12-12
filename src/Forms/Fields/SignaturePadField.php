<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Entelechy\Architect\Forms\Validation\SignatureDataUrl;
use InvalidArgumentException;

/**
 * Canvas-based signature capture. Values are bounded PNG data URLs; null represents an empty/cleared pad.
 */
class SignaturePadField extends Field
{
    public const MAX_WIDTH = 2048;

    public const MAX_HEIGHT = 1024;

    public const MAX_BYTES = 2_000_000;

    private string $penColor = '#000000';

    private string $backgroundColor = '#ffffff';

    private int $width = 640;

    private int $height = 220;

    private float $strokeWidth = 2.5;

    private int $maxBytes = 262_144;

    public function penColor(string $color): static
    {
        $clone = clone $this;
        $clone->penColor = $color;

        return $clone;
    }

    public function backgroundColor(string $color): static
    {
        $clone = clone $this;
        $clone->backgroundColor = $color;

        return $clone;
    }

    /** Internal canvas dimensions. Displayed width remains responsive within the configured width. */
    public function dimensions(int $width, int $height): static
    {
        if ($width < 1 || $width > self::MAX_WIDTH || $height < 1 || $height > self::MAX_HEIGHT) {
            throw new InvalidArgumentException(
                'Signature dimensions must be between 1x1 and '.self::MAX_WIDTH.'x'.self::MAX_HEIGHT.'.',
            );
        }

        $clone = clone $this;
        $clone->width = $width;
        $clone->height = $height;

        return $clone;
    }

    public function strokeWidth(int|float $width): static
    {
        $width = (float) $width;
        if (! is_finite($width) || $width < 0.5 || $width > 20) {
            throw new InvalidArgumentException('Signature stroke width must be between 0.5 and 20 pixels.');
        }

        $clone = clone $this;
        $clone->strokeWidth = $width;

        return $clone;
    }

    /** Maximum decoded PNG size accepted on the server and reported to the browser. */
    public function maxBytes(int $bytes): static
    {
        if ($bytes < 1 || $bytes > self::MAX_BYTES) {
            throw new InvalidArgumentException(
                'Signature maximum bytes must be between 1 and '.self::MAX_BYTES.'.',
            );
        }

        $clone = clone $this;
        $clone->maxBytes = $bytes;

        return $clone;
    }

    public function getPenColor(): string
    {
        return $this->penColor;
    }

    public function getBackgroundColor(): string
    {
        return $this->backgroundColor;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    public function getStrokeWidth(): float
    {
        return $this->strokeWidth;
    }

    public function getMaxBytes(): int
    {
        return $this->maxBytes;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.signature-pad';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'string';
        $rules[] = new SignatureDataUrl($this->maxBytes, $this->width, $this->height);

        return $rules;
    }
}
