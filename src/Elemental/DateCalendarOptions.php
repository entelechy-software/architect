<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Validation for <x-architect::date-calendar>: every date is a real `YYYY-MM-DD` day, so nothing the host passes in can
 * reach the page as anything but a date, a number or a known name.
 */
final class DateCalendarOptions
{
    public const MODES = ['single', 'multiple', 'range'];

    public static function date(mixed $value, string $what): string
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException("A date calendar {$what} must be a real date written YYYY-MM-DD.");
        }

        return $value;
    }

    /** @return list<string> */
    public static function dates(mixed $values, string $what): array
    {
        if (! is_array($values) || ! array_is_list($values) || count($values) > 500) {
            throw new InvalidArgumentException("A date calendar {$what} must be a list of at most 500 dates.");
        }

        return array_map(static fn (mixed $value): string => self::date($value, $what), $values);
    }

    /** @return list<int> */
    public static function weekdays(mixed $values): array
    {
        if (! is_array($values) || ! array_is_list($values) || array_filter($values, static fn (mixed $day): bool => ! is_int($day) || $day < 0 || $day > 6) !== []) {
            throw new InvalidArgumentException('Date calendar disabled weekdays must be a list of integers from 0 (Sunday) to 6 (Saturday).');
        }

        return array_values(array_unique($values));
    }

    public static function locale(mixed $locale): ?string
    {
        if ($locale === null) {
            return null;
        }
        if (! is_string($locale) || preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8}){0,3}$/D', $locale) !== 1) {
            throw new InvalidArgumentException('A date calendar locale must be a BCP 47 language tag such as en-GB.');
        }

        return $locale;
    }

    public static function timezone(mixed $timezone): ?string
    {
        if ($timezone === null) {
            return null;
        }
        if (! is_string($timezone) || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException('A date calendar timezone must be an IANA time zone such as Europe/London.');
        }

        return $timezone;
    }

    /**
     * The initial value in the shape the mode needs: a date or null, a list of dates, or a start/end pair.
     *
     * @return string|list<string>|array{start: string|null, end: string|null}|null
     */
    public static function value(mixed $value, string $mode): string|array|null
    {
        if ($mode === 'single') {
            return $value === null || $value === '' ? null : self::date($value, 'value');
        }
        if ($mode === 'multiple') {
            $dates = self::dates($value ?? [], 'value');
            sort($dates);

            return array_values(array_unique($dates));
        }

        if ($value === null) {
            return ['start' => null, 'end' => null];
        }
        if (! is_array($value) || array_diff(array_keys($value), ['start', 'end']) !== []) {
            throw new InvalidArgumentException('A range date calendar value must be an array with start and end.');
        }
        $start = ($value['start'] ?? null) === null ? null : self::date($value['start'], 'range start');
        $end = ($value['end'] ?? null) === null ? null : self::date($value['end'], 'range end');
        if ($end !== null && ($start === null || $end < $start)) {
            throw new InvalidArgumentException('A date calendar range must end on or after its start.');
        }

        return ['start' => $start, 'end' => $end];
    }
}
