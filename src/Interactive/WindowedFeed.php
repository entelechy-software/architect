<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Stringable;

final class WindowedFeed implements Htmlable
{
    /** @param list<mixed> $items */
    private function __construct(
        private readonly string $id,
        private array $items,
        private string|Closure $key,
        private Closure $renderItem,
    ) {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $id) !== 1) {
            throw new \InvalidArgumentException('A WindowedFeed id must begin with a letter and contain only letters, numbers, dashes or underscores.');
        }
    }

    /**
     * @param  array<array-key, mixed>  $items  A finite snapshot; a host may append records after the load-more event.
     * @param  string|Closure(mixed): int|string  $key  Stable, unique identity for every item.
     * @param  Closure(mixed): (string|Htmlable|View)  $renderItem  Return a safe string, Htmlable or rendered view.
     */
    public static function make(string $id, array $items, string|Closure $key, Closure $renderItem): self
    {
        return new self($id, array_values($items), $key, $renderItem);
    }

    private string $ariaLabel = 'Items';

    private int $itemHeight = 48;

    private int $overscan = 8;

    private int $maxVisibleItems = 40;

    private int $loadMoreThreshold = 8;

    private string $direction = 'vertical';

    private bool $hasMore = false;

    private bool $loading = false;

    private ?string $error = null;

    private ?string $emptyMessage = null;

    private bool $reorderable = false;

    private ?Closure $groupBy = null;

    private ?Closure $groupLabel = null;

    public function ariaLabel(string $label): self
    {
        if (trim($label) === '') {
            throw new \InvalidArgumentException('WindowedFeed ariaLabel must not be blank.');
        }

        $clone = clone $this;
        $clone->ariaLabel = trim($label);

        return $clone;
    }

    public function itemHeight(int $pixels): self
    {
        if ($pixels < 24 || $pixels > 512) {
            throw new \InvalidArgumentException("WindowedFeed itemHeight must be between 24 and 512 pixels, got {$pixels}.");
        }

        $clone = clone $this;
        $clone->itemHeight = $pixels;

        return $clone;
    }

    public function overscan(int $items): self
    {
        if ($items < 0 || $items > 8) {
            throw new \InvalidArgumentException("WindowedFeed overscan must be between 0 and 8 items per side, got {$items}.");
        }

        $clone = clone $this;
        $clone->overscan = $items;

        return $clone;
    }

    public function maxVisibleItems(int $items): self
    {
        if ($items < 1 || $items > 40) {
            throw new \InvalidArgumentException("WindowedFeed maxVisibleItems must be between 1 and 40, got {$items}.");
        }

        $clone = clone $this;
        $clone->maxVisibleItems = $items;

        return $clone;
    }

    public function direction(string $direction): self
    {
        if (! in_array($direction, ['vertical', 'horizontal'], true)) {
            throw new \InvalidArgumentException("WindowedFeed direction must be 'vertical' or 'horizontal', got '{$direction}'.");
        }

        $clone = clone $this;
        $clone->direction = $direction;

        return $clone;
    }

    public function groupBy(Closure $group, ?Closure $label = null): self
    {
        $clone = clone $this;
        $clone->groupBy = $group;
        $clone->groupLabel = $label;

        return $clone;
    }

    public function hasMore(bool $hasMore = true, int $threshold = 8): self
    {
        if ($threshold < 0 || $threshold > 100) {
            throw new \InvalidArgumentException("WindowedFeed load-more threshold must be between 0 and 100 items, got {$threshold}.");
        }

        $clone = clone $this;
        $clone->hasMore = $hasMore;
        $clone->loadMoreThreshold = $threshold;

        return $clone;
    }

    public function loading(bool $loading = true): self
    {
        $clone = clone $this;
        $clone->loading = $loading;

        return $clone;
    }

    public function error(?string $message): self
    {
        $clone = clone $this;
        $clone->error = $message === null || trim($message) === '' ? null : trim($message);

        return $clone;
    }

    public function emptyMessage(string $message): self
    {
        $clone = clone $this;
        $clone->emptyMessage = $message;

        return $clone;
    }

    public function reorderable(bool $reorderable = true): self
    {
        $clone = clone $this;
        $clone->reorderable = $reorderable;

        return $clone;
    }

    public function render(): string
    {
        if ($this->reorderable && $this->groupBy !== null) {
            throw new \LogicException('WindowedFeed item reordering cannot be combined with grouping.');
        }

        $entries = [];
        $seenKeys = [];
        $previousGroup = null;
        $hasPreviousGroup = false;
        $itemIndex = 0;

        foreach ($this->items as $item) {
            $key = $this->key instanceof Closure ? ($this->key)($item) : data_get($item, $this->key);
            if (! is_string($key) && ! is_int($key)) {
                throw new \UnexpectedValueException('WindowedFeed item keys must resolve to strings or integers.');
            }

            $key = (string) $key;
            if ($key === '') {
                throw new \UnexpectedValueException('WindowedFeed item keys must not be empty.');
            }
            if (isset($seenKeys[$key])) {
                throw new \UnexpectedValueException("WindowedFeed item keys must be unique; '{$key}' occurs more than once.");
            }
            $seenKeys[$key] = true;

            if ($this->groupBy !== null) {
                $group = ($this->groupBy)($item);
                $groupKey = self::stringifyGroup($group);

                if (! $hasPreviousGroup || $groupKey !== $previousGroup) {
                    $label = $this->groupLabel === null ? $groupKey : ($this->groupLabel)($group, $item);
                    $entries[] = [
                        'type' => 'group',
                        'key' => 'group:'.hash('sha256', $groupKey).':'.$itemIndex,
                        'label' => self::stringifyGroup($label),
                        'itemIndex' => $itemIndex,
                    ];
                    $previousGroup = $groupKey;
                    $hasPreviousGroup = true;
                }
            }

            $content = ($this->renderItem)($item);
            $html = match (true) {
                $content instanceof View => $content->render(),
                $content instanceof Htmlable => $content->toHtml(),
                is_string($content) => e($content),
                default => throw new \UnexpectedValueException('WindowedFeed renderItem must return a string, Htmlable or view.'),
            };

            $entries[] = [
                'type' => 'item',
                'key' => $key,
                'itemIndex' => $itemIndex++,
                'html' => $html,
            ];
        }

        return view('architect::interactive.windowed-feed', [
            'feed' => $this,
            'entries' => $entries,
        ])->render();
    }

    private static function stringifyGroup(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_scalar($value) => (string) $value,
            $value instanceof Stringable => (string) $value,
            default => throw new \UnexpectedValueException('WindowedFeed group keys and labels must be scalar, Stringable or null.'),
        };
    }

    public function getId(): string
    {
        return $this->id;
    }

    /** @return list<mixed> */
    public function getItems(): array
    {
        return $this->items;
    }

    public function getItemHeight(): int
    {
        return $this->itemHeight;
    }

    public function getOverscan(): int
    {
        return $this->overscan;
    }

    public function getMaxVisibleItems(): int
    {
        return $this->maxVisibleItems;
    }

    public function getDirection(): string
    {
        return $this->direction;
    }

    public function getLoadMoreThreshold(): int
    {
        return $this->loadMoreThreshold;
    }

    public function hasMoreItems(): bool
    {
        return $this->hasMore;
    }

    public function isLoading(): bool
    {
        return $this->loading;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getEmptyMessage(): string
    {
        return $this->emptyMessage ?? __('architect::architect.windowed_feed_empty');
    }

    public function isReorderable(): bool
    {
        return $this->reorderable;
    }

    public function getAriaLabel(): string
    {
        return $this->ariaLabel;
    }

    public function toHtml(): string
    {
        return $this->render();
    }

    public function __toString(): string
    {
        return $this->render();
    }
}
