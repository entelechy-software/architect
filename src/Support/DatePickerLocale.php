<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support;

use InvalidArgumentException;

final class DatePickerLocale
{
    /** @var list<string> */
    public const SUPPORTED = [
        'ar', 'at', 'az', 'be', 'bg', 'bn', 'bs', 'ca', 'ckb', 'cat', 'cs', 'cy', 'da', 'de',
        'default', 'en', 'eo', 'es', 'et', 'fa', 'fi', 'fo', 'fr', 'gr', 'he', 'hi', 'hr',
        'hu', 'hy', 'id', 'is', 'it', 'ja', 'ka', 'ko', 'km', 'kz', 'lt', 'lv', 'mk', 'mn',
        'ms', 'my', 'nl', 'nn', 'no', 'pa', 'pl', 'pt', 'ro', 'ru', 'si', 'sk', 'sl', 'sq',
        'sr', 'sv', 'th', 'tr', 'uk', 'vn', 'zh', 'zh_tw', 'uz', 'uz_latn',
    ];

    public static function current(): ?string
    {
        $locale = config('architect.date_picker_locale');
        if ($locale === null) {
            return null;
        }

        if (! is_string($locale) || ! in_array($locale, self::SUPPORTED, true)) {
            throw new InvalidArgumentException('architect.date_picker_locale must be null or a supported Flatpickr locale identifier.');
        }

        return $locale;
    }
}
