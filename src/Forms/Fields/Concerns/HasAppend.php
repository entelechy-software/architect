<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields\Concerns;

/**
 * Plain text bolted on after the field's control, outside its border, on the same line: "[ 3 ] times a week". Unlike
 * suffix(), which sits inside the control's border, it reads as part of a sentence. It is presentational only: it is
 * not part of the submitted value. Screen readers hear it as part of the field's description.
 *
 * The text is shown exactly as given: leading (and inner) spaces are kept, so appendText('   kg') leaves a wider gap.
 */
trait HasAppend
{
    private ?string $append = null;

    public function append(?string $text): static
    {
        $clone = clone $this;
        $clone->append = $text === null || trim($text) === '' ? null : $text;

        return $clone;
    }

    /** The same as append(). */
    public function appendText(?string $text): static
    {
        return $this->append($text);
    }

    public function getAppend(): ?string
    {
        return $this->append;
    }
}
