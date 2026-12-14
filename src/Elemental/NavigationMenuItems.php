<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

use InvalidArgumentException;

/**
 * Validates the items of <x-architect::navigation-menu>: a site's top-level navigation, where an item is a link or opens a panel of links.
 *
 * An item has a `label` and either an `href`, or a `panel`: a list of groups, each with an optional `heading` and `links`
 * (`label`, `href`, optional `description`, `icon`, `active`). A link item may also be `active`. Links accept relative, http(s),
 * mailto and tel URLs only.
 */
final class NavigationMenuItems
{
    /**
     * @param  array<int, mixed>  $items
     * @return list<array<string, mixed>>
     */
    public static function normalise(array $items): array
    {
        if (! array_is_list($items) || $items === [] || count($items) > 12) {
            throw new InvalidArgumentException('A navigation menu requires a list of one to 12 items.');
        }

        return array_map(static function (mixed $item): array {
            if (! is_array($item) || array_diff(array_keys($item), ['label', 'href', 'panel', 'active']) !== []) {
                throw new InvalidArgumentException('A navigation menu item must be an array using only label, href, panel and active.');
            }
            self::text($item['label'] ?? null, 'label');
            if (isset($item['active']) && ! is_bool($item['active'])) {
                throw new InvalidArgumentException('A navigation menu active flag must be true or false.');
            }
            $hasPanel = isset($item['panel']);
            if ($hasPanel === isset($item['href'])) {
                throw new InvalidArgumentException('A navigation menu item needs either an href or a panel, not both.');
            }
            if (! $hasPanel && ! SafeUrl::allows($item['href'])) {
                throw new InvalidArgumentException('A navigation menu href must be a relative, http(s), mailto or tel URL.');
            }

            return [
                'label' => $item['label'],
                'href' => $item['href'] ?? null,
                'active' => $item['active'] ?? false,
                'panel' => $hasPanel ? self::panel($item['panel']) : null,
            ];
        }, $items);
    }

    /**
     * @return list<array{heading: ?string, links: list<array<string, mixed>>}>
     */
    private static function panel(mixed $panel): array
    {
        if (! is_array($panel) || ! array_is_list($panel) || $panel === [] || count($panel) > 6) {
            throw new InvalidArgumentException('A navigation panel requires a list of one to six groups.');
        }

        return array_map(static function (mixed $group): array {
            if (! is_array($group) || array_diff(array_keys($group), ['heading', 'links']) !== [] || ! isset($group['links']) || ! is_array($group['links']) || ! array_is_list($group['links']) || $group['links'] === [] || count($group['links']) > 12) {
                throw new InvalidArgumentException('A navigation group needs one to 12 links and may have a heading.');
            }
            if (isset($group['heading'])) {
                self::text($group['heading'], 'heading');
            }

            return ['heading' => $group['heading'] ?? null, 'links' => array_map(static function (mixed $link): array {
                if (! is_array($link) || array_diff(array_keys($link), ['label', 'href', 'description', 'icon', 'active']) !== []) {
                    throw new InvalidArgumentException('A navigation link must be an array using only label, href, description, icon and active.');
                }
                self::text($link['label'] ?? null, 'link label');
                if (! SafeUrl::allows($link['href'] ?? null)) {
                    throw new InvalidArgumentException('A navigation link must have a relative, http(s), mailto or tel href.');
                }
                if (isset($link['description']) && (! is_string($link['description']) || strlen($link['description']) > 200)) {
                    throw new InvalidArgumentException('A navigation link description must be a short string.');
                }
                if (isset($link['icon']) && (! is_string($link['icon']) || preg_match('/^[a-z0-9 _-]{1,60}$/D', $link['icon']) !== 1)) {
                    throw new InvalidArgumentException('A navigation link icon must be a Font Awesome class list.');
                }
                if (isset($link['active']) && ! is_bool($link['active'])) {
                    throw new InvalidArgumentException('A navigation link active flag must be true or false.');
                }

                return ['label' => $link['label'], 'href' => $link['href'], 'description' => $link['description'] ?? null, 'icon' => $link['icon'] ?? null, 'active' => $link['active'] ?? false];
            }, $group['links'])];
        }, $panel);
    }

    private static function text(mixed $value, string $what): void
    {
        if (! is_string($value) || trim($value) === '' || strlen($value) > 120) {
            throw new InvalidArgumentException("A navigation {$what} must be a non-empty string of at most 120 characters.");
        }
    }
}
