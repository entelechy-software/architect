<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Entelechy\Architect\Forms\Validation\DateRange;
use InvalidArgumentException;

/**
 * Date range input — Wave B (FORMS_FEATURE_PLAN.md Phase 3).
 *
 * Value shape: ['start' => 'd/m/Y', 'end' => 'd/m/Y'].
 *
 * Both endpoints and their ordering are validated on the server.
 */
class DateRangeField extends Field
{
    private ?string $minDate = null;

    private ?string $maxDate = null;

    public function minDate(string $date): static
    {
        $this->assertBound($date);
        $clone = clone $this;
        $clone->minDate = $date;

        return $clone;
    }

    public function maxDate(string $date): static
    {
        $this->assertBound($date);
        $clone = clone $this;
        $clone->maxDate = $date;

        return $clone;
    }

    public function getMinDate(): ?string
    {
        return $this->minDate;
    }

    public function getMaxDate(): ?string
    {
        return $this->maxDate;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.date-range';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'array';
        $rules[] = 'size:2';
        $rules[] = new DateRange('d/m/Y', $this->minDate, $this->maxDate);

        return $rules;
    }

    private function assertBound(string $date): void
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Date bounds must use the Y-m-d format.');
        }
    }
}
