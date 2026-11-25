<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

/**
 * Drag & drop upload with progress bar, optionally accepting multiple files.
 */
class FileUpload extends Field
{
    private bool $multiple = false;

    private ?string $accept = null;

    private ?int $maxSizeKb = null;

    private string $disk = 'public';

    private ?int $maxFiles = null;

    private ?int $minFiles = null;

    private ?string $storeDirectory = null;

    public function multiple(bool $multiple = true): static
    {
        $clone = clone $this;
        $clone->multiple = $multiple;

        return $clone;
    }

    public function accept(string $accept): static
    {
        $clone = clone $this;
        $clone->accept = $accept;

        return $clone;
    }

    public function maxSize(int $kilobytes): static
    {
        $clone = clone $this;
        $clone->maxSizeKb = $kilobytes;

        return $clone;
    }

    public function disk(string $disk): static
    {
        $clone = clone $this;
        $clone->disk = $disk;

        return $clone;
    }

    /** Most files allowed on a multiple() field. */
    public function maxFiles(int $count): static
    {
        $clone = clone $this;
        $clone->maxFiles = $count;

        return $clone;
    }

    /** Fewest files required on a multiple() field (once any are given, or always with required()). */
    public function minFiles(int $count): static
    {
        $clone = clone $this;
        $clone->minFiles = $count;

        return $clone;
    }

    /**
     * Stores each uploaded file on the field's disk() under this directory when the form is submitted,
     * and hands saveUsing() the stored path(s) instead of temporary uploads. A single-file field gives
     * a path string, a multiple() field a list of them. Without this, saveUsing() receives the
     * temporary uploads and decides where they go.
     */
    public function storeTo(string $directory): static
    {
        $clone = clone $this;
        $clone->storeDirectory = trim($directory, '/');

        return $clone;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    public function getAccept(): ?string
    {
        return $this->accept;
    }

    public function getMaxSizeKb(): ?int
    {
        return $this->maxSizeKb;
    }

    public function getMaxFiles(): ?int
    {
        return $this->maxFiles;
    }

    public function getMinFiles(): ?int
    {
        return $this->minFiles;
    }

    public function getStoreDirectory(): ?string
    {
        return $this->storeDirectory;
    }

    public function getDisk(): string
    {
        return $this->disk;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.file-upload';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();

        if ($this->isMultiple()) {
            $rules[] = 'array';

            if ($this->maxFiles !== null) {
                $rules[] = "max:{$this->maxFiles}";
            }

            if ($this->minFiles !== null) {
                $rules[] = "min:{$this->minFiles}";
            }

            return $rules;
        }

        return [...$rules, 'file', ...$this->fileRules()];
    }

    /**
     * Rules applied to each uploaded file when multiple() is on. The engines validate them against
     * `formData.{name}.*`, so size and type limits apply per file rather than to the array.
     *
     * @return array<int, string>
     */
    public function getItemRules(): array
    {
        return $this->isMultiple() ? ['file', ...$this->fileRules()] : [];
    }

    /** @return array<int, string> */
    private function fileRules(): array
    {
        $rules = [];

        if ($this->maxSizeKb !== null) {
            $rules[] = "max:{$this->maxSizeKb}";
        }

        $extensions = [];
        $mimeTypes = [];

        foreach (array_filter(array_map('trim', explode(',', (string) $this->getAccept()))) as $token) {
            if (str_contains($token, '/')) {
                $mimeTypes[] = $token;
            } else {
                $extensions[] = ltrim($token, '.');
            }
        }

        if ($extensions !== []) {
            $rules[] = 'mimes:'.implode(',', $extensions);
        }

        if ($mimeTypes !== []) {
            $rules[] = 'mimetypes:'.implode(',', $mimeTypes);
        }

        return $rules;
    }
}
