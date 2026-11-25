<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Entelechy\Architect\Forms\Fields\Concerns\HasImageOutput;
use InvalidArgumentException;

/**
 * Take a photo with the device camera (getUserMedia) and upload the captured frame. Camera access needs
 * a secure context (https or localhost) and the user's permission; if either is missing the field says
 * so and nothing is uploaded.
 */
class CameraCaptureField extends FileUpload
{
    use HasImageOutput;

    private string $facingMode = 'user';

    private int $maxWidth = 1280;

    /** @param  'user'|'environment'  $mode  `user` is the front (selfie) camera, `environment` the rear one. */
    public function facingMode(string $mode): static
    {
        if (! in_array($mode, ['user', 'environment'], true)) {
            throw new InvalidArgumentException("Unsupported facing mode '{$mode}'. Use user or environment.");
        }

        $clone = clone $this;
        $clone->facingMode = $mode;

        return $clone;
    }

    /** Longest edge allowed for the captured image; larger frames are scaled down. */
    public function maxWidth(int $pixels): static
    {
        $clone = clone $this;
        $clone->maxWidth = max(64, $pixels);

        return $clone;
    }

    public function getFacingMode(): string
    {
        return $this->facingMode;
    }

    public function getMaxWidth(): int
    {
        return $this->maxWidth;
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
        return 'architect::forms.fields.camera-capture';
    }

    public function getRules(): array
    {
        return [...parent::getRules(), 'image'];
    }
}
