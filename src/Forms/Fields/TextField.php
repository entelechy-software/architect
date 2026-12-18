<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Entelechy\Architect\Forms\Fields\Concerns\HasAppend;
use Entelechy\Architect\Forms\Fields\Concerns\HasSuffix;

/**
 * Single-line text input.
 */
class TextField extends Field
{
    use HasAppend;
    use HasSuffix;

    private ?int $maxLength = null;

    private bool $showCharCount = false;

    private ?string $charCountMessage = null;

    private string $charCountMode = 'countup';

    private ?string $inputType = null;

    private ?string $inputMode = null;

    /**
     * The browser input type: `text` (default), `password` (masks what is typed, and tells browsers not to autofill it),
     * `email`, `tel`, `url` or `search`.
     */
    public function inputType(string $type): static
    {
        if (! in_array($type, ['text', 'password', 'email', 'tel', 'url', 'search'], true)) {
            throw new \InvalidArgumentException("inputType must be text, password, email, tel, url or search, got '{$type}'");
        }

        $clone = clone $this;
        $clone->inputType = $type;

        return $clone;
    }

    /** The on-screen keyboard to offer: `numeric`, `decimal`, `tel`, `email`, `url`, `search` or `text`. */
    public function inputMode(string $mode): static
    {
        if (! in_array($mode, ['none', 'text', 'tel', 'url', 'email', 'numeric', 'decimal', 'search'], true)) {
            throw new \InvalidArgumentException("inputMode is not a valid input mode: '{$mode}'");
        }

        $clone = clone $this;
        $clone->inputMode = $mode;

        return $clone;
    }

    public function getInputType(): ?string
    {
        return $this->inputType;
    }

    public function getInputMode(): ?string
    {
        return $this->inputMode;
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
     *                                       counts characters remaining until maxLength().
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
        return 'architect::forms.fields.text';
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
