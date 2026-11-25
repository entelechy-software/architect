<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Entelechy\Architect\Forms\Fields\Concerns\HasImageOutput;
use InvalidArgumentException;

/**
 * Pick an image, pan and zoom it inside a fixed-ratio frame, and upload only the cropped result. The
 * crop is made in the browser, so the server stores (and validates) the cropped file, not the original.
 */
class ImageCropField extends FileUpload
{
    use HasImageOutput;

    private float $ratio = 1.0;

    private int $outputWidth = 512;

    private bool $circular = false;

    /**
     * Width : height of the crop frame, as "16:9", "4:3", "1:1" or a number (width / height).
     */
    public function aspectRatio(string|float|int $ratio): static
    {
        $value = is_string($ratio) && str_contains($ratio, ':')
            ? $this->parseRatio($ratio)
            : (float) $ratio;

        if ($value <= 0) {
            throw new InvalidArgumentException("Invalid aspect ratio '{$ratio}'.");
        }

        $clone = clone $this;
        $clone->ratio = $value;

        return $clone;
    }

    /** Width in pixels of the cropped image; the height follows from the aspect ratio. */
    public function outputWidth(int $pixels): static
    {
        $clone = clone $this;
        $clone->outputWidth = max(16, $pixels);

        return $clone;
    }

    /** Shows the crop frame as a circle (a preview mask only: the saved image is still a rectangle). */
    public function circular(bool $circular = true): static
    {
        $clone = clone $this;
        $clone->circular = $circular;

        return $clone;
    }

    public function getRatio(): float
    {
        return $this->ratio;
    }

    public function getOutputWidth(): int
    {
        return $this->outputWidth;
    }

    public function getOutputHeight(): int
    {
        return max(1, (int) round($this->outputWidth / $this->ratio));
    }

    public function isCircular(): bool
    {
        return $this->circular;
    }

    public function isMultiple(): bool
    {
        return false;
    }

    public function getAccept(): ?string
    {
        return parent::getAccept() ?? 'image/*';
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.image-crop';
    }

    public function getRules(): array
    {
        return [...parent::getRules(), 'image'];
    }

    private function parseRatio(string $ratio): float
    {
        [$width, $height] = array_map('floatval', explode(':', $ratio, 2) + [1 => '1']);

        return $height > 0 ? $width / $height : 0.0;
    }
}
