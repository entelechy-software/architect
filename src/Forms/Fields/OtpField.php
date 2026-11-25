<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

/**
 * Fixed-length numeric one-time-password / PIN input — Wave B
 * (FORMS_FEATURE_PLAN.md Phase 3).
 */
class OtpField extends Field
{
    private int $length = 6;

    private bool $segmented = false;

    private bool $submitOnComplete = false;

    public function length(int $length): static
    {
        $clone = clone $this;
        $clone->length = $length;

        return $clone;
    }

    /**
     * Renders one box per digit instead of a single text input: typing advances to the next box,
     * Backspace steps back, arrow keys move between boxes and pasting (or an SMS autofill) spreads
     * the code across them.
     */
    public function segmented(bool $segmented = true): static
    {
        $clone = clone $this;
        $clone->segmented = $segmented;

        return $clone;
    }

    /** Submits the form as soon as every box is filled. Only applies to segmented() fields. */
    public function submitOnComplete(bool $submit = true): static
    {
        $clone = clone $this;
        $clone->submitOnComplete = $submit;

        return $clone;
    }

    public function isSegmented(): bool
    {
        return $this->segmented;
    }

    public function shouldSubmitOnComplete(): bool
    {
        return $this->submitOnComplete;
    }

    public function getLength(): int
    {
        return $this->length;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.otp';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'string';
        $rules[] = "size:{$this->length}";
        $rules[] = 'regex:/^\d+$/';

        return $rules;
    }
}
