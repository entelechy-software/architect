<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

use InvalidArgumentException;

/**
 * The items of a right-click (or long-press, or Shift+F10) menu. Hand it to <x-architect::context-menu> to attach it to
 * an element, or to many elements at once with a selector:
 *
 *   $menu = Architect::contextMenu('file')
 *       ->item('Open', href: route('files.show', $file))
 *       ->item('Rename', event: 'file:rename', icon: 'fas fa-pen')
 *       ->separator()
 *       ->item('Delete', event: 'file:delete', icon: 'fas fa-trash', color: 'danger', visible: $canDelete);
 *
 *   <x-architect::context-menu :menu="$menu" selector="[data-file]"> ... </x-architect::context-menu>
 *
 * What an item does when chosen: `href` goes to a URL, `event` dispatches that window event, `wire` calls that method on the
 * surrounding Livewire component. Each is given the context of the element that was clicked (its `data-context` JSON).
 * The menu is only ever an extra way to reach an action: do not make it the only one.
 */
final class ContextMenu
{
    public const COLORS = ['default', 'primary', 'success', 'warning', 'danger'];

    /** @var list<array<string, mixed>> */
    private array $items = [];

    private function __construct(private readonly string $name) {}

    public static function make(string $name): self
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $name) !== 1) {
            throw new InvalidArgumentException("A context menu name may only contain letters, numbers, dashes and underscores, '{$name}' given.");
        }

        return new self($name);
    }

    /**
     * Rebuilds a menu from the array shape produced by toArray() or written by hand: a list of items (keys as in item(), plus
     * `separator => true` for a divider).
     *
     * @param  list<mixed>  $items
     */
    public static function fromArray(string $name, array $items): self
    {
        $menu = self::make($name);

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                throw new InvalidArgumentException("Context menu item #{$index} must be an array.");
            }

            if (($item['separator'] ?? false) === true) {
                $menu = $menu->separator();

                continue;
            }

            $unknown = array_diff(array_keys($item), ['label', 'key', 'href', 'event', 'wire', 'icon', 'color', 'disabled', 'shortcut', 'visible', 'newTab']);

            if ($unknown !== []) {
                throw new InvalidArgumentException("Context menu item #{$index} has unknown keys: ".implode(', ', $unknown).'.');
            }

            if (! isset($item['label']) || ! is_string($item['label'])) {
                throw new InvalidArgumentException("Context menu item #{$index} needs a string 'label'.");
            }

            $menu = $menu->item(
                $item['label'],
                key: $item['key'] ?? null,
                href: $item['href'] ?? null,
                event: $item['event'] ?? null,
                wire: $item['wire'] ?? null,
                icon: $item['icon'] ?? null,
                color: $item['color'] ?? 'default',
                disabled: (bool) ($item['disabled'] ?? false),
                shortcut: $item['shortcut'] ?? null,
                visible: (bool) ($item['visible'] ?? true),
                newTab: (bool) ($item['newTab'] ?? false),
            );
        }

        return $menu;
    }

    /**
     * Adds an item. Give it one action: `href` (a URL), `event` (a window event name) or `wire` (a Livewire method name). An item with
     * none, or with `disabled`, cannot be chosen. `visible: false` leaves the item out entirely (use it for permission checks).
     * `key` identifies the item (default: its label, lowercased); a target can hide or disable items by key.
     */
    public function item(
        string $label,
        ?string $key = null,
        ?string $href = null,
        ?string $event = null,
        ?string $wire = null,
        ?string $icon = null,
        string $color = 'default',
        bool $disabled = false,
        ?string $shortcut = null,
        bool $visible = true,
        bool $newTab = false,
    ): self {
        if (trim($label) === '') {
            throw new InvalidArgumentException('A context menu item needs a label.');
        }

        if (! in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException('A context menu item colour must be one of: '.implode(', ', self::COLORS).". '{$color}' given.");
        }

        if (count(array_filter([$href, $event, $wire], fn (?string $v): bool => $v !== null)) > 1) {
            throw new InvalidArgumentException("The context menu item '{$label}' can have only one of href, event and wire.");
        }

        if ($href !== null && ! self::isSafeHref($href)) {
            throw new InvalidArgumentException("The context menu item '{$label}' has an unsafe href; use a relative URL or http, https, mailto or tel.");
        }

        if ($event !== null && preg_match('/^[A-Za-z0-9_.:-]+$/', $event) !== 1) {
            throw new InvalidArgumentException("'{$event}' is not a valid event name.");
        }

        if ($wire !== null && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $wire) !== 1) {
            throw new InvalidArgumentException("'{$wire}' is not a valid Livewire method name.");
        }

        if ($icon !== null && preg_match('/^[A-Za-z0-9 _-]+$/', $icon) !== 1) {
            throw new InvalidArgumentException("'{$icon}' is not a valid icon class.");
        }

        $key ??= trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($label)), '-');

        if ($key === '' || preg_match('/^[A-Za-z0-9_-]+$/', $key) !== 1) {
            throw new InvalidArgumentException("The context menu item '{$label}' needs a key made of letters, numbers, dashes or underscores.");
        }

        foreach ($this->items as $existing) {
            if (($existing['key'] ?? null) === $key) {
                throw new InvalidArgumentException("The context menu already has an item with the key '{$key}'.");
            }
        }

        $clone = clone $this;

        if ($visible) {
            $clone->items[] = array_filter([
                'key' => $key,
                'label' => $label,
                'href' => $href,
                'newTab' => $newTab ? true : null,
                'event' => $event,
                'wire' => $wire,
                'icon' => $icon,
                'color' => $color === 'default' ? null : $color,
                'disabled' => $disabled ? true : null,
                'shortcut' => $shortcut,
            ], fn (mixed $v): bool => $v !== null);
        }

        return $clone;
    }

    public function separator(): self
    {
        $clone = clone $this;
        $clone->items[] = ['separator' => true];

        return $clone;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * The items as the browser receives them. Dividers at the start or end, and doubled ones, are dropped.
     *
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        $items = [];

        foreach ($this->items as $item) {
            $isSeparator = ($item['separator'] ?? false) === true;
            $previousIsSeparator = $items !== [] && (($items[count($items) - 1]['separator'] ?? false) === true);

            if ($isSeparator && ($items === [] || $previousIsSeparator)) {
                continue;
            }

            $items[] = $item;
        }

        if ($items !== [] && (($items[count($items) - 1]['separator'] ?? false) === true)) {
            array_pop($items);
        }

        return $items;
    }

    public static function isSafeHref(string $href): bool
    {
        $href = trim($href);

        if ($href === '' || preg_match('/[\x00-\x1f]/', $href) === 1) {
            return false;
        }

        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $href) === 1) {
            return preg_match('/^(https?|mailto|tel):/i', $href) === 1;
        }

        return ! str_starts_with($href, '//');
    }
}
