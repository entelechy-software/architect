<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support;

use InvalidArgumentException;
use Locale;
use ResourceBundle;
use RuntimeException;

final class LocaleFormatter
{
    /** @var list<string>|null */
    private static ?array $availableLocales = null;

    public static function locale(): string
    {
        $locale = self::canonicalLocale(app()->getLocale());

        if ($locale !== null && in_array($locale, self::availableLocales(), true)) {
            return $locale;
        }

        $fallback = self::canonicalLocale((string) config('app.fallback_locale', 'en'));

        if ($fallback !== null && in_array($fallback, self::availableLocales(), true)) {
            return $fallback;
        }

        throw new InvalidArgumentException('The active and fallback application locales must be supported by ICU.');
    }

    private static function canonicalLocale(string $locale): ?string
    {
        $canonical = Locale::canonicalize($locale);

        return is_string($canonical) ? $canonical : null;
    }

    /** @return list<string> */
    private static function availableLocales(): array
    {
        if (self::$availableLocales !== null) {
            return self::$availableLocales;
        }

        $locales = ResourceBundle::getLocales('');

        if ($locales === false) {
            throw new RuntimeException('Unable to load supported ICU locales.');
        }

        return self::$availableLocales = array_values($locales);
    }
}
