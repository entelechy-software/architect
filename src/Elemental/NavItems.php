<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

use InvalidArgumentException;

/**
 * Validates the navigation of <x-architect::sidebar-layout>.
 *
 * An item is an array with a `label` and either an `href` (relative, http(s), mailto or tel) or `children` (one nested level of
 * further links), and optionally `icon` (Font Awesome classes), `badge` (short text), `active` (marks the current page) and
 * `disabled`. `['label' => 'Group', 'heading' => true]` is a heading between groups.
 */
final class NavItems
{
    /**
     * @param  array<int, mixed>  $items
     * @return list<array<string, mixed>>
     */
    public static function normalise(array $items, int $depth = 1): array
    {
        if (! array_is_list($items) || $items === [] || count($items) > 60) {
            throw new InvalidArgumentException('Navigation requires a list of one to 60 items.');
        }
        if ($depth > 2) {
            throw new InvalidArgumentException('Sidebar navigation can be nested one level deep.');
        }

        return array_map(static function (mixed $item) use ($depth): array {
            if (! is_array($item) || array_diff(array_keys($item), ['label', 'href', 'icon', 'badge', 'active', 'disabled', 'children', 'heading']) !== []) {
                throw new InvalidArgumentException('A navigation item must be an array using only label, href, icon, badge, active, disabled, children and heading.');
            }
            if (! isset($item['label']) || ! is_string($item['label']) || trim($item['label']) === '') {
                throw new InvalidArgumentException('Every navigation item needs a non-empty label.');
            }
            if (($item['heading'] ?? false) === true) {
                return ['type' => 'heading', 'label' => $item['label']];
            }
            if (isset($item['href']) && ! SafeUrl::allows($item['href'])) {
                throw new InvalidArgumentException('A navigation link must be a relative, http(s), mailto or tel URL.');
            }
            if (isset($item['icon']) && (! is_string($item['icon']) || preg_match('/^[a-z0-9 _-]{1,60}$/D', $item['icon']) !== 1)) {
                throw new InvalidArgumentException('A navigation icon must be a Font Awesome class list.');
            }
            if (isset($item['badge']) && (! is_string($item['badge']) || strlen($item['badge']) > 20)) {
                throw new InvalidArgumentException('A navigation badge must be a short string.');
            }
            foreach (['active', 'disabled'] as $flag) {
                if (isset($item[$flag]) && ! is_bool($item[$flag])) {
                    throw new InvalidArgumentException("A navigation {$flag} flag must be true or false.");
                }
            }
            $href = $item['href'] ?? null;
            $children = $item['children'] ?? null;
            if ($children === null && $href === null) {
                throw new InvalidArgumentException('A navigation item needs an href or children.');
            }
            if ($children !== null && $href !== null) {
                throw new InvalidArgumentException('A navigation item with children cannot also have an href.');
            }
            if ($children !== null && ! is_array($children)) {
                throw new InvalidArgumentException('Navigation children must be a list of items.');
            }
            $children = $children !== null ? self::normalise($children, $depth + 1) : null;

            return [
                'type' => $children !== null ? 'group' : 'link',
                'label' => $item['label'],
                'href' => $href,
                'icon' => $item['icon'] ?? null,
                'badge' => $item['badge'] ?? null,
                'active' => $item['active'] ?? false,
                'disabled' => $item['disabled'] ?? false,
                'children' => $children,
            ];
        }, $items);
    }
}
