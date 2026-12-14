<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

use InvalidArgumentException;

/**
 * Validates and normalises the items of <x-architect::menu> and <x-architect::menubar>.
 *
 * An item is an array with a `label` and optionally: `href` (relative, http(s), mailto or tel), `event` (a window event to
 * dispatch), `value`, `icon` (Font Awesome classes), `shortcut` (display text), `disabled`, `color` (`default` or `danger`),
 * `checked` (makes it a checkbox item) and `children` (a submenu). `'-'` is a separator; `['label' => 'Group', 'heading' => true]`
 * is a heading. Nesting is limited to three levels so a menu stays usable.
 */
final class MenuItems
{
    public const MAX_DEPTH = 3;

    public const MAX_ITEMS = 60;

    /**
     * @param  array<int, mixed>  $items
     * @return list<array<string, mixed>>
     */
    public static function normalise(array $items, int $depth = 1): array
    {
        if (! array_is_list($items) || $items === [] || count($items) > self::MAX_ITEMS) {
            throw new InvalidArgumentException('A menu requires a list of one to '.self::MAX_ITEMS.' items.');
        }
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('Menus can be nested at most '.self::MAX_DEPTH.' levels deep.');
        }

        return array_map(static fn (mixed $item): array => self::item($item, $depth), $items);
    }

    /** @return array<string, mixed> */
    private static function item(mixed $item, int $depth): array
    {
        if ($item === '-') {
            return ['type' => 'separator'];
        }
        if (! is_array($item) || array_diff(array_keys($item), ['label', 'href', 'event', 'value', 'icon', 'shortcut', 'disabled', 'color', 'checked', 'children', 'heading']) !== []) {
            throw new InvalidArgumentException('A menu item must be "-" or an array using only label, href, event, value, icon, shortcut, disabled, color, checked, children and heading.');
        }
        if (! isset($item['label']) || ! is_string($item['label']) || trim($item['label']) === '') {
            throw new InvalidArgumentException('Every menu item needs a non-empty label.');
        }
        if (($item['heading'] ?? false) === true) {
            return ['type' => 'heading', 'label' => $item['label']];
        }
        if (isset($item['href']) && ! SafeUrl::allows($item['href'])) {
            throw new InvalidArgumentException('A menu item link must be a relative, http(s), mailto or tel URL.');
        }
        if (isset($item['event']) && (! is_string($item['event']) || preg_match('/^[A-Za-z][A-Za-z0-9:._-]{0,80}$/D', $item['event']) !== 1)) {
            throw new InvalidArgumentException('A menu item event must be a window event name.');
        }
        if (isset($item['icon']) && (! is_string($item['icon']) || preg_match('/^[a-z0-9 _-]{1,60}$/D', $item['icon']) !== 1)) {
            throw new InvalidArgumentException('A menu item icon must be a Font Awesome class list.');
        }
        foreach (['value', 'shortcut'] as $text) {
            if (isset($item[$text]) && (! is_string($item[$text]) || strlen($item[$text]) > 120)) {
                throw new InvalidArgumentException("A menu item {$text} must be a short string.");
            }
        }
        if (isset($item['disabled']) && ! is_bool($item['disabled'])) {
            throw new InvalidArgumentException('A menu item disabled flag must be true or false.');
        }
        if (isset($item['checked']) && ! is_bool($item['checked'])) {
            throw new InvalidArgumentException('A menu item checked flag must be true or false.');
        }
        if (isset($item['color']) && ! in_array($item['color'], ['default', 'danger'], true)) {
            throw new InvalidArgumentException('A menu item color must be default or danger.');
        }
        $children = isset($item['children']) ? self::normalise($item['children'], $depth + 1) : null;
        if ($children !== null && (isset($item['href']) || isset($item['event']) || isset($item['checked']))) {
            throw new InvalidArgumentException('A menu item with a submenu cannot also have a link, event or checked state.');
        }

        return [
            'type' => $children !== null ? 'submenu' : (array_key_exists('checked', $item) ? 'checkbox' : 'item'),
            'label' => $item['label'],
            'href' => $item['href'] ?? null,
            'event' => $item['event'] ?? null,
            'value' => $item['value'] ?? null,
            'icon' => $item['icon'] ?? null,
            'shortcut' => $item['shortcut'] ?? null,
            'disabled' => $item['disabled'] ?? false,
            'danger' => ($item['color'] ?? 'default') === 'danger',
            'checked' => $item['checked'] ?? null,
            'children' => $children,
        ];
    }
}
