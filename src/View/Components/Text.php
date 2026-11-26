<?php

declare(strict_types=1);

namespace Entelechy\Architect\View\Components;

use Entelechy\Architect\Support\Style\HasStyleVisibility;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * `<x-architect::text size="lg" weight="semibold">`: the type scale (size, weight, line height) as a component, for
 * prose on your own pages.
 *
 * The scale is the `--arch-font-*` and `--arch-line-height-*` tokens every Architect component already uses. Each prop is
 * written as a data attribute (`data-size="lg"`) that the stylesheet has one rule for per value, so values come from fixed
 * lists, follow dark mode and themes, and can change at a breakpoint (`size:lg="xl"`). A prop that is not given inherits.
 */
class Text extends Component
{
    use HasStyleVisibility;

    public const SIZES = ['xs', 'sm', 'md', 'lg', 'xl', '2xl'];

    public const WEIGHTS = ['normal', 'medium', 'semibold', 'bold'];

    public const LEADINGS = ['tight', 'normal', 'loose'];

    public const COLORS = ['default', 'muted', 'primary', 'success', 'warning', 'danger', 'info'];

    public const ALIGNS = ['left', 'center', 'right', 'justify'];

    public const TRANSFORMS = ['uppercase', 'lowercase', 'capitalize'];

    /** The elements the text may be. What it is (a heading, a paragraph) is separate from how it looks. */
    public const TAGS = ['p', 'span', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'label', 'small', 'strong', 'em', 'blockquote', 'li', 'dt', 'dd', 'legend', 'figcaption'];

    public string $element;

    public function __construct(
        public ?string $size = null,
        public ?string $weight = null,
        public ?string $leading = null,
        public ?string $color = null,
        public ?string $align = null,
        public ?string $transform = null,
        public bool $truncate = false,
        public bool $mono = false,
        public bool $italic = false,
        string $tag = 'p',
        public mixed $visible = true,
        public ?string $can = null,
    ) {
        $this->size = self::choose('size', $size, self::SIZES);
        $this->weight = self::choose('weight', $weight, self::WEIGHTS);
        $this->leading = self::choose('leading', $leading, self::LEADINGS);
        $this->color = self::choose('color', $color, self::COLORS);
        $this->align = self::choose('align', $align, self::ALIGNS);
        $this->transform = self::choose('transform', $transform, self::TRANSFORMS);
        $this->element = self::choose('tag', $tag, self::TAGS) ?? 'p';
    }

    public function render(): View
    {
        return view('architect::components.text');
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function choose(string $prop, ?string $value, array $allowed): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = strtolower(trim($value));

        if (in_array($value, $allowed, true)) {
            return $value;
        }

        // A bad value is a template mistake: loud while developing, ignored in production so a page never breaks over it.
        if (config('app.debug')) {
            throw new InvalidArgumentException("'{$value}' is not a valid value for the text {$prop} prop (".implode(', ', $allowed).').');
        }

        return null;
    }
}
