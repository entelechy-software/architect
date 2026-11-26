<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Style;

use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;

/**
 * Style helper props that work on every Architect Blade component: `background="surface-alt"`, `shadow="lg"`,
 * `padding="md"` and so on.
 *
 * A component never has to know about them. StyleComposer runs on every `architect::components.*` view, hands the
 * component's attribute bag to apply(), and gets back a bag where each helper prop has been replaced by plain markup:
 * a `data-arch-*` attribute (`data-arch-bg="surface-alt"`) that the stylesheet has one rule for per allowed value.
 * Only values from a fixed list are accepted, and nothing the template author writes reaches the page as CSS.
 *
 * Because the values are design tokens, they follow dark mode and named themes without any extra work.
 *
 * A prop that the component declares itself in `@props([...])` (a modal's `size`, a picture's `width`) is left alone.
 */
final class StyleProps
{
    /** The spacing scale: the `--arch-gap-*` tokens, plus none. */
    private const SPACE = ['none', 'xs', 'sm', 'md', 'lg', 'xl'];

    /** Widths: keywords, the container scale (20rem to 64rem, plus prose) and fractions of the parent. */
    private const WIDTHS = ['auto', 'full', 'fit', 'min', 'max', 'screen', 'xs', 'sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl', 'prose', '1/2', '1/3', '2/3', '1/4', '3/4'];

    /** Heights: keywords and the first part of the same scale. */
    private const HEIGHTS = ['auto', 'full', 'fit', 'min', 'max', 'screen', 'xs', 'sm', 'md', 'lg', 'xl', '2xl', '3xl'];

    /** Screen classes for hide-on / show-on: mobile is below md (768px), tablet is md up to lg (1024px), desktop is lg and up. */
    public const DEVICES = ['mobile', 'tablet', 'desktop'];

    /** The breakpoints a `prop:breakpoint` attribute may name (Tailwind's min-widths). */
    public const BREAKPOINTS = ['sm', 'md', 'lg', 'xl', '2xl'];

    private const SPACE_AUTO = ['none', 'xs', 'sm', 'md', 'lg', 'xl', 'auto'];

    /**
     * Helper prop => its data attribute and the values it accepts.
     *
     * `flag` is the value a bare prop (`<x-architect::card border>`) stands for. `bool` maps true/false (and the strings
     * 'true'/'false') to a value; an empty one means "leave the component's own default". `native` marks a prop that is
     * also a real HTML attribute (`width`, `height`): a value that is not one of the tokens is left on the element as the
     * attribute it always was, instead of being rejected. `multi` takes a space or comma separated list of tokens.
     *
     * @var array<string, array{attr: string, tokens: list<string>, flag?: string, bool?: array{true: string, false: string}, native?: true, multi?: true}>
     */
    private const PROPS = [
        'background' => [
            'attr' => 'data-arch-bg',
            'tokens' => ['surface', 'surface-alt', 'glass', 'primary-muted', 'success-muted', 'warning-muted', 'danger-muted', 'info-muted', 'transparent'],
        ],
        'border' => ['attr' => 'data-arch-border', 'tokens' => ['solid', 'dashed', 'dotted', 'none'], 'flag' => 'solid'],
        'border-color' => ['attr' => 'data-arch-border-color', 'tokens' => ['default', 'primary', 'success', 'warning', 'danger', 'info', 'muted', 'text']],
        'border-width' => ['attr' => 'data-arch-border-width', 'tokens' => ['0', '1', '2', '4']],
        'radius' => ['attr' => 'data-arch-radius', 'tokens' => ['none', 'sm', 'md', 'lg', 'full']],
        'padding' => ['attr' => 'data-arch-p', 'tokens' => self::SPACE],
        'padding-x' => ['attr' => 'data-arch-px', 'tokens' => self::SPACE],
        'padding-y' => ['attr' => 'data-arch-py', 'tokens' => self::SPACE],
        'margin' => ['attr' => 'data-arch-m', 'tokens' => self::SPACE_AUTO],
        'margin-x' => ['attr' => 'data-arch-mx', 'tokens' => self::SPACE_AUTO],
        'margin-y' => ['attr' => 'data-arch-my', 'tokens' => self::SPACE_AUTO],
        'gap' => ['attr' => 'data-arch-gap', 'tokens' => self::SPACE],
        'width' => ['attr' => 'data-arch-w', 'tokens' => self::WIDTHS, 'native' => true],
        'min-width' => ['attr' => 'data-arch-minw', 'tokens' => self::WIDTHS],
        'max-width' => ['attr' => 'data-arch-maxw', 'tokens' => [...self::WIDTHS, 'none']],
        'height' => ['attr' => 'data-arch-h', 'tokens' => self::HEIGHTS, 'native' => true],
        'min-height' => ['attr' => 'data-arch-minh', 'tokens' => self::HEIGHTS],
        'max-height' => ['attr' => 'data-arch-maxh', 'tokens' => [...self::HEIGHTS, 'none']],
        'hide-on' => ['attr' => 'data-arch-hide', 'tokens' => self::DEVICES, 'multi' => true],
        'show-on' => ['attr' => 'data-arch-show', 'tokens' => self::DEVICES, 'multi' => true],
        'shadow' => ['attr' => 'data-arch-shadow', 'tokens' => ['none', 'sm', 'md', 'lg'], 'bool' => ['true' => '', 'false' => 'none']],
    ];

    /** @var array<string, list<string>> */
    private static array $declared = [];

    /** @return list<string> the helper props this version knows */
    public static function names(): array
    {
        return array_keys(self::PROPS);
    }

    /** @return list<string> the values a helper prop accepts */
    public static function tokens(string $prop): array
    {
        return self::PROPS[$prop]['tokens'] ?? [];
    }

    /**
     * Replaces the helper props in the bag with their markup.
     *
     * @param  list<string>  $declared  Props the component declares itself; these are not touched.
     */
    public static function apply(ComponentAttributeBag $bag, array $declared = []): ComponentAttributeBag
    {
        $attributes = $bag->getAttributes();
        $found = false;

        // `visible` and `can` are decided before rendering (StyleVisibility). They are removed here so they never show
        // up as HTML attributes; if the component is rendering anyway (an application replaced Blade's component
        // resolver), it is hidden from view as a fallback rather than shown.
        $gate = array_intersect_key($attributes, array_flip(array_diff(['visible', 'can'], $declared)));

        if ($gate !== []) {
            $found = true;
            $attributes = array_diff_key($attributes, $gate);

            if (! StyleVisibility::allowed($gate)) {
                $attributes['hidden'] = 'hidden';
                $attributes['data-arch-hidden'] = '';
            }
        }

        $responsive = [];

        foreach ($bag->getAttributes() as $key => $value) {
            if (preg_match('/^([A-Za-z][A-Za-z0-9-]*):('.implode('|', self::BREAKPOINTS).')$/', (string) $key, $match) === 1) {
                $found = true;
                unset($attributes[$key]);
                self::collectResponsive($responsive, self::kebab($match[1]), $match[2], $value);

                continue;
            }

            $prop = self::prop((string) $key);

            if ($prop === null || in_array($prop, $declared, true)) {
                continue;
            }

            $token = self::token($prop, $value);

            if ($token === null && isset(self::PROPS[$prop]['native'])) {
                continue;
            }

            $found = true;
            unset($attributes[$key]);

            if ($token === null) {
                self::reject($prop, $value);

                continue;
            }

            if ($token !== '') {
                $attributes[self::PROPS[$prop]['attr']] = $token;
            }
        }

        if ($responsive !== []) {
            // An attribute bag writes quotes as \" rather than &quot;, which JSON cannot survive, so the quotes are entities here.
            $attributes['data-arch-responsive'] = htmlspecialchars((string) json_encode($responsive, JSON_UNESCAPED_SLASHES), ENT_QUOTES);
        }

        return $found ? new ComponentAttributeBag($attributes) : $bag;
    }

    /**
     * Records one `prop:breakpoint` override: which attribute to change at which breakpoint, and to what.
     *
     * A helper prop changes its own data attribute and takes the same values as without a breakpoint. Any other prop
     * changes `data-{prop}`, the attribute components render their `size`, `color` and `variant` as, and takes a plain word.
     *
     * @param  array<string, array<string, string>>  $responsive
     */
    private static function collectResponsive(array &$responsive, string $prop, string $breakpoint, mixed $value): void
    {
        if (isset(self::PROPS[$prop]) && ! isset(self::PROPS[$prop]['multi'])) {
            $attribute = self::PROPS[$prop]['attr'];
            $token = self::token($prop, $value);
        } elseif (isset(self::PROPS[$prop])) {
            $attribute = null;
            $token = null;
        } else {
            $attribute = 'data-'.$prop;
            $token = is_string($value) || is_int($value) ? (string) $value : null;
            $token = $token !== null && preg_match('/^[A-Za-z0-9_.\/-]{1,40}$/', $token) === 1 ? $token : null;
        }

        if ($attribute === null || $token === null) {
            self::reject($prop.':'.$breakpoint, $value);

            return;
        }

        $responsive[$attribute][$breakpoint] = $token;
    }

    /** The token a prop value stands for, or null when it is not allowed. */
    public static function token(string $prop, mixed $value): ?string
    {
        if (! isset(self::PROPS[$prop])) {
            return null;
        }

        if (isset(self::PROPS[$prop]['multi'])) {
            return self::tokenList($prop, $value);
        }

        if (isset(self::PROPS[$prop]['flag']) && ($value === true || $value === '')) {
            return self::PROPS[$prop]['flag'];
        }

        if (isset(self::PROPS[$prop]['bool'])) {
            $bool = is_bool($value) ? $value : (['true' => true, 'false' => false][is_string($value) ? strtolower(trim($value)) : ''] ?? null);

            if ($bool !== null) {
                return self::PROPS[$prop]['bool'][$bool ? 'true' : 'false'];
            }
        }

        if (is_int($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return in_array($value, self::PROPS[$prop]['tokens'], true) ? $value : null;
    }

    /** A list of tokens ("mobile tablet" or "mobile, tablet"), as one canonical string; null if any is not allowed or none is given. */
    private static function tokenList(string $prop, mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $parts = preg_split('/[\s,]+/', strtolower(trim($value)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($parts === [] || array_diff($parts, self::PROPS[$prop]['tokens']) !== []) {
            return null;
        }

        return implode(' ', array_values(array_intersect(self::PROPS[$prop]['tokens'], $parts)));
    }

    /**
     * The props a component's template declares in `@props([...])`, so a component that owns `width` keeps it.
     *
     * @return list<string>
     */
    public static function declaredBy(string $path): array
    {
        if (isset(self::$declared[$path])) {
            return self::$declared[$path];
        }

        $names = [];
        $source = is_file($path) ? (string) file_get_contents($path) : '';

        if (preg_match('/@props\(\s*\[(.*?)\]\s*\)/s', $source, $block) === 1) {
            preg_match_all('/[\'"]([A-Za-z][A-Za-z0-9_-]*)[\'"]\s*(?:=>|,|\])/', $block[1].']', $matches);
            $names = array_map(fn (string $name): string => self::kebab($name), $matches[1]);
        }

        return self::$declared[$path] = array_values(array_unique($names));
    }

    private static function prop(string $key): ?string
    {
        $name = self::kebab($key);

        return isset(self::PROPS[$name]) ? $name : null;
    }

    private static function kebab(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name));
    }

    /** A bad value is a template mistake: loud while developing, ignored in production so a page never breaks over it. */
    private static function reject(string $prop, mixed $value): void
    {
        if (config('app.debug')) {
            throw new InvalidArgumentException("'".(is_scalar($value) ? (string) $value : gettype($value))."' is not a valid value for the {$prop} prop.");
        }
    }
}
