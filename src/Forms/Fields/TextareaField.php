<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

/**
 * Multi-line text input.
 */
class TextareaField extends Field
{
    private int $rows = 4;

    private ?int $maxLength = null;

    private bool $showCharCount = false;

    private ?string $charCountMessage = null;

    private string $charCountMode = 'countup';

    public function rows(int $rows): static
    {
        $clone = clone $this;
        $clone->rows = $rows;

        return $clone;
    }

    public function maxLength(int $length): static
    {
        $clone = clone $this;
        $clone->maxLength = $length;

        return $clone;
    }

    /**
     * @param  bool|string  $show  Pass a string to customise the display message, using "#" as a
     *                             placeholder for the live number (e.g. "You have # characters remaining").
     * @param  'countup'|'countdown'  $mode  'countup' counts characters typed (default); 'countdown'
     *                                        counts characters remaining until maxLength().
     */
    public function showCharCount(bool|string $show = true, string $mode = 'countup'): static
    {
        if (! in_array($mode, ['countup', 'countdown'], true)) {
            throw new \InvalidArgumentException("showCharCount mode must be 'countup' or 'countdown', got '{$mode}'");
        }

        $clone = clone $this;
        $clone->showCharCount = $show !== false;
        $clone->charCountMessage = is_string($show) ? $show : null;
        $clone->charCountMode = $mode;

        return $clone;
    }

    public function getRows(): int
    {
        return $this->rows;
    }

    public function getMaxLength(): ?int
    {
        return $this->maxLength;
    }

    public function getShowCharCount(): bool
    {
        return $this->showCharCount;
    }

    public function getCharCountMessage(): ?string
    {
        return $this->charCountMessage;
    }

    public function getCharCountMode(): string
    {
        return $this->charCountMode;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.textarea';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'string';

        if ($this->maxLength !== null) {
            $rules[] = "max:{$this->maxLength}";
        }

        return $rules;
    }
}
