<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

final class ClockTime implements ValidationRule
{
    /** @param array<array-key, mixed> $disabled */
    public function __construct(
        private readonly bool $seconds = false,
        private readonly int $step = 60,
        private readonly ?string $min = null,
        private readonly ?string $max = null,
        private readonly array $disabled = [],
        private readonly bool $range = false,
        private readonly bool $overnight = false,
        private readonly bool $required = false,
    ) {
        if ($step < 1 || $step > 86400 || (! $seconds && $step % 60 !== 0)) {
            throw new InvalidArgumentException('Invalid time interval for the configured precision.');
        }
        foreach (array_filter([$min, $max], static fn ($value) => $value !== null) as $value) {
            if (self::parse($value, $seconds) === null) {
                throw new InvalidArgumentException('Invalid time bound for the configured precision.');
            }
        }
        foreach ($disabled as $value) {
            if (! is_string($value) || self::parse($value, $seconds) === null) {
                throw new InvalidArgumentException('Invalid disabled time for the configured precision.');
            }
        }
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->range) {
            if (! is_array($value) || count($value) !== 2 || ! array_key_exists('start', $value) || ! array_key_exists('end', $value)) {
                $fail(__('architect::architect.forms_time_range_invalid'));

                return;
            }
            if (($value['start'] === '' || $value['start'] === null) && ($value['end'] === '' || $value['end'] === null)) {
                if ($this->required) {
                    $fail(__('architect::architect.forms_time_range_invalid'));
                }

                return;
            }
            $start = $this->checked($value['start']);
            $end = $this->checked($value['end']);
            if ($start === null || $end === null) {
                $fail(__('architect::architect.forms_time_invalid'));
            } elseif (! $this->overnight && $start > $end) {
                $fail(__('architect::architect.forms_time_order'));
            }

            return;
        }

        if ($this->checked($value) === null) {
            $fail(__('architect::architect.forms_time_invalid'));
        }
    }

    private function checked(mixed $value): ?int
    {
        if (! is_string($value) || ($time = self::parse($value, $this->seconds)) === null) {
            return null;
        }
        $min = $this->min === null ? null : self::parse($this->min, $this->seconds);
        $max = $this->max === null ? null : self::parse($this->max, $this->seconds);
        if ($min !== null && $max !== null && $min > $max) {
            if ($time < $min && $time > $max) {
                return null;
            }
        } elseif (($min !== null && $time < $min) || ($max !== null && $time > $max)) {
            return null;
        }
        if (($time - ($min ?? 0)) % $this->step !== 0) {
            return null;
        }
        foreach ($this->disabled as $disabled) {
            if ($time === self::parse($disabled, $this->seconds)) {
                return null;
            }
        }

        return $time;
    }

    private static function parse(string $value, bool $seconds): ?int
    {
        if (! preg_match($seconds ? '/^([01][0-9]|2[0-3]):([0-5][0-9])(?::([0-5][0-9]))?$/' : '/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $value, $parts)) {
            return null;
        }

        return (int) $parts[1] * 3600 + (int) $parts[2] * 60 + (int) ($parts[3] ?? 0);
    }
}
