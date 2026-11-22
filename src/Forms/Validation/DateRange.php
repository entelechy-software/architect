<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Validation;

use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;

final class DateRange implements ValidationRule
{
    public function __construct(
        private readonly string $format,
        private readonly ?string $minDate = null,
        private readonly ?string $maxDate = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value) || count($value) !== 2 || ! isset($value['start'], $value['end'])
            || ! is_string($value['start']) || ! is_string($value['end'])) {
            $fail('The '.$attribute.' must contain a start and end date.');

            return;
        }

        $start = $this->parse($value['start'], $this->format);
        $end = $this->parse($value['end'], $this->format);
        if ($start === null || $end === null) {
            $fail('The '.$attribute.' must contain valid start and end dates in '.$this->format.' format.');

            return;
        }

        if ($start > $end) {
            $fail('The '.$attribute.' start must not be after its end.');
        }

        if (($this->minDate !== null && $start->format('Y-m-d') < $this->minDate)
            || ($this->maxDate !== null && $end->format('Y-m-d') > $this->maxDate)) {
            $fail('The '.$attribute.' is outside the permitted date range.');
        }
    }

    private function parse(string $value, string $format): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!'.$format, $value);

        return $date !== false && $date->format($format) === $value ? $date : null;
    }
}
