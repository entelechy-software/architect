<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

use InvalidArgumentException;

/**
 * Validates the options of <x-architect::command-menu> and <x-architect::combobox>.
 *
 * An option is an array with a unique non-empty string `value` and a `label`, and optionally `keywords` (extra searchable
 * text), `group`, `description`, `icon` (Font Awesome classes), `shortcut` (display text), `disabled`, `href` (a safe URL) and
 * `event` (a window event name). A plain `['value' => 'Label']` map is accepted for simple lists.
 */
final class ChoiceItems
{
    public const MAX_ITEMS = 500;

    /**
     * Validates the options of a remote source: its address must be a relative or http(s) URL, and the settings sane.
     *
     * @return array{source: string, param: string, minChars: int, debounce: int}|null
     */
    public static function remote(mixed $source, mixed $param, mixed $minChars, mixed $debounce): ?array
    {
        if ($source === null) {
            return null;
        }
        if (! is_string($source) || ! SafeUrl::allows($source) || preg_match('#^(mailto|tel):#i', $source) === 1) {
            throw new InvalidArgumentException('A remote source must be a relative or http(s) URL.');
        }
        if (! is_string($param) || preg_match('/^[A-Za-z][A-Za-z0-9_]{0,30}$/D', $param) !== 1) {
            throw new InvalidArgumentException('A remote source query parameter must be a plain name such as q.');
        }
        if (! is_int($minChars) || $minChars < 0 || $minChars > 5 || ! is_int($debounce) || $debounce < 0 || $debounce > 2000) {
            throw new InvalidArgumentException('A remote source needs minChars from 0 to 5 and a debounce from 0 to 2000 milliseconds.');
        }

        return ['source' => $source, 'param' => $param, 'minChars' => $minChars, 'debounce' => $debounce];
    }

    /**
     * @param  array<int|string, mixed>  $options
     * @return list<array<string, mixed>>
     */
    public static function normalise(array $options, bool $allowEmpty = false): array
    {
        if (($options === [] && ! $allowEmpty) || count($options) > self::MAX_ITEMS) {
            throw new InvalidArgumentException('Options must be a list of one to '.self::MAX_ITEMS.' items.');
        }

        if (! array_is_list($options)) {
            $options = array_map(static fn (mixed $label, mixed $value): array => ['value' => (string) $value, 'label' => $label], $options, array_keys($options));
        }

        $seen = [];

        return array_map(static function (mixed $option) use (&$seen): array {
            if (! is_array($option) || array_diff(array_keys($option), ['value', 'label', 'keywords', 'group', 'description', 'icon', 'shortcut', 'disabled', 'href', 'event']) !== []) {
                throw new InvalidArgumentException('An option must be an array using only value, label, keywords, group, description, icon, shortcut, disabled, href and event.');
            }
            foreach (['value', 'label'] as $required) {
                if (! isset($option[$required]) || ! is_string($option[$required]) || trim($option[$required]) === '') {
                    throw new InvalidArgumentException("Every option needs a non-empty string {$required}.");
                }
            }
            if (in_array($option['value'], $seen, true)) {
                throw new InvalidArgumentException("Option values must be unique; '{$option['value']}' is repeated.");
            }
            $seen[] = $option['value'];
            foreach (['keywords', 'group', 'description', 'shortcut'] as $text) {
                if (isset($option[$text]) && (! is_string($option[$text]) || strlen($option[$text]) > 300)) {
                    throw new InvalidArgumentException("An option {$text} must be a short string.");
                }
            }
            if (isset($option['icon']) && (! is_string($option['icon']) || preg_match('/^[a-z0-9 _-]{1,60}$/D', $option['icon']) !== 1)) {
                throw new InvalidArgumentException('An option icon must be a Font Awesome class list.');
            }
            if (isset($option['disabled']) && ! is_bool($option['disabled'])) {
                throw new InvalidArgumentException('An option disabled flag must be true or false.');
            }
            if (isset($option['href']) && ! SafeUrl::allows($option['href'])) {
                throw new InvalidArgumentException('An option link must be a relative, http(s), mailto or tel URL.');
            }
            if (isset($option['event']) && (! is_string($option['event']) || preg_match('/^[A-Za-z][A-Za-z0-9:._-]{0,80}$/D', $option['event']) !== 1)) {
                throw new InvalidArgumentException('An option event must be a window event name.');
            }

            return [
                'value' => $option['value'],
                'label' => $option['label'],
                'keywords' => $option['keywords'] ?? '',
                'group' => $option['group'] ?? null,
                'description' => $option['description'] ?? null,
                'icon' => $option['icon'] ?? null,
                'shortcut' => $option['shortcut'] ?? null,
                'disabled' => $option['disabled'] ?? false,
                'href' => $option['href'] ?? null,
                'event' => $option['event'] ?? null,
            ];
        }, $options);
    }
}
