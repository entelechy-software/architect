<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * A small floating panel anchored to a trigger: richer than a tooltip (links, short forms), lighter than a modal.
 *
 * Echo it in a Blade view ({{ $popover }}) or call render(). The same markup is available as
 * <x-architect::popover> when a trigger or body needs to be written inline.
 *
 * The panel is a native top-layer popover, so it is never clipped by an overflow:hidden ancestor and always
 * sits above modals, slide-overs and sticky headers. Open and close it from anywhere with the window events
 * `architect:popover:open:{name}`, `architect:popover:close:{name}` and `architect:popover:toggle:{name}`.
 */
final class Popover implements Htmlable
{
    public const PLACEMENTS = [
        'top', 'top-start', 'top-end',
        'bottom', 'bottom-start', 'bottom-end',
        'left', 'left-start', 'left-end',
        'right', 'right-start', 'right-end',
    ];

    public const TRIGGERS = ['button', 'icon', 'text'];

    public const OPEN_ON = ['click', 'hover'];

    private string $triggerType = 'button';

    private ?string $triggerLabel = null;

    private ?string $triggerIcon = null;

    private string $placement = 'bottom';

    private ?string $title = null;

    private string|Htmlable|View|Closure|null $content = null;

    private string $openOn = 'click';

    private bool $dismissOnClickOutside = true;

    private bool $dismissOnEscape = true;

    private bool $closeButton = false;

    private bool $arrow = true;

    private int $offset = 8;

    private int $width = 320;

    private function __construct(private readonly string $name) {}

    public static function make(string $name): self
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $name) !== 1) {
            throw new InvalidArgumentException("A popover name may only contain letters, numbers, dashes and underscores, '{$name}' given.");
        }

        return new self($name);
    }

    /**
     * What the user clicks. 'button' shows $label, 'text' shows $label as an inline link-style trigger, and
     * 'icon' shows $icon (a Font Awesome class such as 'fas fa-circle-info', or just 'circle-info') with $label
     * as its accessible name.
     */
    public function trigger(string $type = 'button', ?string $label = null, ?string $icon = null): self
    {
        if (! in_array($type, self::TRIGGERS, true)) {
            throw new InvalidArgumentException("Unknown popover trigger '{$type}'; use ".implode(', ', self::TRIGGERS).'.');
        }

        $clone = clone $this;
        $clone->triggerType = $type;
        $clone->triggerLabel = $label;
        $clone->triggerIcon = $icon;

        return $clone;
    }

    /** Where the panel sits relative to the trigger; it flips to the opposite side when there is no room. */
    public function placement(string $placement): self
    {
        if (! in_array($placement, self::PLACEMENTS, true)) {
            throw new InvalidArgumentException("Unknown popover placement '{$placement}'; use one of: ".implode(', ', self::PLACEMENTS).'.');
        }

        $clone = clone $this;
        $clone->placement = $placement;

        return $clone;
    }

    public function title(string $title): self
    {
        $clone = clone $this;
        $clone->title = $title;

        return $clone;
    }

    /**
     * The panel body. Plain strings are escaped; pass an Htmlable (HtmlString, a view) for markup. A Closure is
     * called when the popover renders and may return any of those.
     */
    public function content(string|Htmlable|View|Closure $content): self
    {
        $clone = clone $this;
        $clone->content = $content;

        return $clone;
    }

    /** 'click' (default) toggles on click; 'hover' also opens on hover and keyboard focus and stays open while the pointer is over the panel. */
    public function openOn(string $mode): self
    {
        if (! in_array($mode, self::OPEN_ON, true)) {
            throw new InvalidArgumentException("Unknown popover open mode '{$mode}'; use ".implode(', ', self::OPEN_ON).'.');
        }

        $clone = clone $this;
        $clone->openOn = $mode;

        return $clone;
    }

    /** Close when the user presses outside the panel and trigger. On by default. */
    public function dismissOnClickOutside(bool $dismiss = true): self
    {
        $clone = clone $this;
        $clone->dismissOnClickOutside = $dismiss;

        return $clone;
    }

    /** Close on Escape and return focus to the trigger. On by default. */
    public function dismissOnEscape(bool $dismiss = true): self
    {
        $clone = clone $this;
        $clone->dismissOnEscape = $dismiss;

        return $clone;
    }

    /** Show a close button in the panel. */
    public function closeButton(bool $show = true): self
    {
        $clone = clone $this;
        $clone->closeButton = $show;

        return $clone;
    }

    /** Show the small pointer towards the trigger. On by default. */
    public function arrow(bool $show = true): self
    {
        $clone = clone $this;
        $clone->arrow = $show;

        return $clone;
    }

    /** Gap in pixels between the trigger and the panel. */
    public function offset(int $pixels): self
    {
        $clone = clone $this;
        $clone->offset = max(0, $pixels);

        return $clone;
    }

    /** Maximum panel width in pixels. */
    public function width(int $pixels): self
    {
        $clone = clone $this;
        $clone->width = max(120, $pixels);

        return $clone;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getId(): string
    {
        return 'arch-popover-'.$this->name;
    }

    public function getTriggerType(): string
    {
        return $this->triggerType;
    }

    public function getTriggerLabel(): string
    {
        return $this->triggerLabel ?? ($this->triggerType === 'icon'
            ? __('architect::architect.popover_more_information')
            : __('architect::architect.popover_details'));
    }

    /** The Font Awesome classes for an icon trigger; a bare name such as 'circle-info' becomes 'fas fa-circle-info'. */
    public function getTriggerIcon(): string
    {
        $icon = trim($this->triggerIcon ?? 'circle-info');

        return str_contains($icon, ' ') || str_starts_with($icon, 'fa-') ? $icon : "fas fa-{$icon}";
    }

    public function getPlacement(): string
    {
        return $this->placement;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getOpenOn(): string
    {
        return $this->openOn;
    }

    public function dismissesOnClickOutside(): bool
    {
        return $this->dismissOnClickOutside;
    }

    public function dismissesOnEscape(): bool
    {
        return $this->dismissOnEscape;
    }

    public function hasCloseButton(): bool
    {
        return $this->closeButton;
    }

    public function hasArrow(): bool
    {
        return $this->arrow;
    }

    public function getOffset(): int
    {
        return $this->offset;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    /** The panel body as safe HTML. */
    public function getContentHtml(): Htmlable
    {
        $content = $this->content instanceof Closure ? ($this->content)() : $this->content;

        return match (true) {
            $content instanceof View => new HtmlString($content->render()),
            $content instanceof Htmlable => $content,
            $content === null => new HtmlString(''),
            default => new HtmlString(e((string) $content)),
        };
    }

    public function render(): string
    {
        return view('architect::elemental.popover', ['popover' => $this])->render();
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
