<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields\Concerns;

/**
 * Text shown after the input, inside the same bordered control: a unit, a domain, a period ("kg", ".example.com",
 * "per month"). It is presentational only: it is not part of the submitted value. Screen readers hear it as part of
 * the field's description.
 */
trait HasSuffix
{
    private ?string $suffix = null;

    public function suffix(?string $text): static
    {
        $clone = clone $this;
        $clone->suffix = $text === null || trim($text) === '' ? null : $text;

        return $clone;
    }

    public function getSuffix(): ?string
    {
        return $this->suffix;
    }
}
