<?php

declare(strict_types=1);

namespace Entelechy\Architect\View\Components;

use Entelechy\Architect\Support\Style\HasStyleVisibility;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * `<x-architect::typed-text :strings="['Welcome', 'Build faster.']" :loop="true" />`: a typewriter effect that types a
 * string, holds it, deletes it and moves on to the next.
 *
 * The server renders the first string as plain text, so with no JavaScript, with `prefers-reduced-motion`, or with
 * `config('architect.animations')` off, that is what the page shows. Otherwise an Alpine component (architectTypedText.js)
 * runs the animation. The strings are only ever put on the page as text, never as markup.
 */
class TypedText extends Component
{
    use HasStyleVisibility;

    public const MAX_STRINGS = 20;

    public const MAX_LENGTH = 300;

    public const TAGS = ['span', 'div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'em'];

    /** @var list<string> */
    public array $items;

    public string $element;

    /** @var array<string, mixed> What the Alpine component is given. */
    public array $options;

    /**
     * @param  array<array-key, mixed>  $strings
     */
    public function __construct(
        array $strings = [],
        public bool $loop = false,
        public int $typeSpeed = 60,
        public int $deleteSpeed = 35,
        public int $pause = 1500,
        public int $startDelay = 0,
        public bool $cursor = true,
        public bool $reserve = true,
        public bool $animate = true,
        public bool $startOnVisible = true,
        string $tag = 'span',
        public mixed $visible = true,
        public ?string $can = null,
    ) {
        $this->items = self::clean($strings);
        $this->element = in_array($tag, self::TAGS, true) ? $tag : self::reject('tag', $tag);
        $this->typeSpeed = max(10, min(1000, $typeSpeed));
        $this->deleteSpeed = max(5, min(1000, $deleteSpeed));
        $this->pause = max(0, min(30000, $pause));
        $this->startDelay = max(0, min(30000, $startDelay));

        $this->options = [
            'strings' => $this->items,
            'loop' => $loop,
            'typeSpeed' => $this->typeSpeed,
            'deleteSpeed' => $this->deleteSpeed,
            'pause' => $this->pause,
            'startDelay' => $this->startDelay,
            'startOnVisible' => $startOnVisible,
        ];
    }

    /** Whether the typing animation runs at all (it still renders the first string if not). */
    public function animated(): bool
    {
        return $this->animate && $this->items !== [] && (bool) config('architect.animations', true);
    }

    /** The longest string, which a hidden copy uses to hold the space the animation will need. */
    public function longest(): string
    {
        $longest = '';

        foreach ($this->items as $item) {
            if (mb_strlen($item) > mb_strlen($longest)) {
                $longest = $item;
            }
        }

        return $longest;
    }

    public function render(): View
    {
        return view('architect::components.typed-text');
    }

    /**
     * @param  array<array-key, mixed>  $strings
     * @return list<string>
     */
    private static function clean(array $strings): array
    {
        $items = [];

        foreach ($strings as $string) {
            if (! is_string($string) && ! is_int($string) && ! is_float($string)) {
                self::reject('strings', gettype($string));

                continue;
            }

            $text = trim(preg_replace('/\s+/u', ' ', (string) $string) ?? '');

            if ($text === '') {
                continue;
            }

            $items[] = mb_substr($text, 0, self::MAX_LENGTH);
        }

        if ($items === []) {
            self::reject('strings', 'no text');
        }

        return array_slice($items, 0, self::MAX_STRINGS);
    }

    /** A template mistake: loud while developing, ignored in production so a page never breaks over it. */
    private static function reject(string $prop, string $value): string
    {
        if (config('app.debug')) {
            throw new InvalidArgumentException("'{$value}' is not valid for the typed-text {$prop} prop".($prop === 'strings' ? ' (give a list of non-empty strings).' : ' ('.implode(', ', self::TAGS).').'));
        }

        return 'span';
    }
}
