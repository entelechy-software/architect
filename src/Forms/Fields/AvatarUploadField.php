<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

/**
 * Single-image upload shown as a round avatar preview with Change / Remove buttons. Uploads through
 * the same path as FileUpload, so disk(), storeTo(), maxSize() and the validation rules all apply.
 */
class AvatarUploadField extends FileUpload
{
    private int $size = 96;

    /** Diameter of the avatar preview in pixels. */
    public function size(int $pixels): static
    {
        $clone = clone $this;
        $clone->size = max(32, $pixels);

        return $clone;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function isMultiple(): bool
    {
        return false;
    }

    public function getAccept(): ?string
    {
        return parent::getAccept() ?? 'image/png,image/jpeg,image/webp,image/gif';
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.avatar-upload';
    }

    public function getRules(): array
    {
        return [...parent::getRules(), 'image'];
    }
}
