<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support;

use Illuminate\Support\HtmlString;

/**
 * Turns the `architect.focus_ring` config into CSS custom properties for the stylesheet's focus ring.
 *
 * The ring itself is pure CSS (see "Focus ring" in architect.css): it already follows the OS "increase contrast"
 * and forced-colours settings. This class only carries the application's overrides, and is emitted by
 *
 * @architectStyles after the stylesheet link so it wins over the defaults.
 *
 * Config (all optional):
 *   color          A CSS colour, or ['light' => …, 'dark' => …]. Plain colours only (hex, rgb(), hsl(), a named
 *                  colour or var(--name)); anything else is ignored and reported by `architect:doctor`.
 *   width          Ring thickness in pixels, 1 to 8.
 *   offset         Gap between element and ring in pixels, -8 to 8 (negative draws the ring inside).
 *   high_contrast  'auto' (default) follows the OS preference; 'always' uses the strong ring for everyone.
 */
final class FocusRing
{
    public const COLOR_PATTERN = '/^(#[0-9a-f]{3,8}|[a-z]{3,30}|(?:rgb|hsl)a?\(\s*[0-9.%\s,\/-]+\)|var\(--[a-z0-9-]+\))$/i';

    /** @return array<string, mixed> */
    public static function config(): array
    {
        $config = config('architect.focus_ring', []);

        return is_array($config) ? $config : [];
    }

    /**
     * The overriding CSS, or an empty string when the config changes nothing.
     *
     * @param  array<string, mixed>|null  $config
     */
    public static function css(?array $config = null): string
    {
        $config ??= self::config();
        $light = [];
        $dark = [];

        if (($config['high_contrast'] ?? 'auto') === 'always') {
            $light = ['--arch-focus-ring-width' => '3px', '--arch-focus-ring-color' => '#000000', '--arch-focus-ring-contrast' => '#ffffff'];
            $dark = ['--arch-focus-ring-color' => '#ffffff', '--arch-focus-ring-contrast' => '#000000'];
        }

        [$lightColor, $darkColor] = self::colors($config['color'] ?? null);

        if ($lightColor !== null) {
            $light['--arch-focus-ring-color'] = $lightColor;
        }

        if ($darkColor !== null) {
            $dark['--arch-focus-ring-color'] = $darkColor;
        }

        if (($width = self::pixels($config['width'] ?? null, 1, 8)) !== null) {
            $light['--arch-focus-ring-width'] = $width;
        }

        if (($offset = self::pixels($config['offset'] ?? null, -8, 8)) !== null) {
            $light['--arch-focus-ring-offset'] = $offset;
        }

        $css = '';

        if ($light !== []) {
            $css .= ':root{'.self::declarations($light).'}';
        }

        if ($dark !== []) {
            $css .= '.dark,[data-theme="dark"]{'.self::declarations($dark).'}';
        }

        return $css;
    }

    public static function styleTag(): HtmlString
    {
        $css = self::css();

        return new HtmlString($css === '' ? '' : '<style id="architect-focus-ring">'.$css.'</style>');
    }

    /**
     * Problems with the config, for `architect:doctor`.
     *
     * @param  array<string, mixed>|null  $config
     * @return list<string>
     */
    public static function problems(?array $config = null): array
    {
        $config ??= self::config();
        $problems = [];

        foreach (['color' => $config['color'] ?? null] as $key => $value) {
            foreach (is_array($value) ? $value : ['' => $value] as $theme => $colour) {
                if ($colour !== null && (! is_string($colour) || preg_match(self::COLOR_PATTERN, trim($colour)) !== 1)) {
                    $where = $theme === '' ? $key : "{$key}.{$theme}";
                    $problems[] = "architect.focus_ring.{$where} is not a plain CSS colour and is ignored (use a hex value, rgb(), hsl(), a colour name or var(--name)).";
                }
            }
        }

        if (is_array($config['color'] ?? null)) {
            foreach (array_keys($config['color']) as $theme) {
                if (! in_array($theme, ['light', 'dark'], true)) {
                    $problems[] = "architect.focus_ring.color.{$theme} is not a theme; use 'light' and 'dark'.";
                }
            }
        }

        foreach (['width' => [1, 8], 'offset' => [-8, 8]] as $key => [$min, $max]) {
            if (isset($config[$key]) && self::pixels($config[$key], $min, $max) === null) {
                $problems[] = "architect.focus_ring.{$key} must be a whole number of pixels from {$min} to {$max}; it is ignored.";
            }
        }

        if (isset($config['high_contrast']) && ! in_array($config['high_contrast'], ['auto', 'always'], true)) {
            $problems[] = "architect.focus_ring.high_contrast must be 'auto' or 'always'; it is treated as 'auto'.";
        }

        return $problems;
    }

    /** @return array{0: ?string, 1: ?string} light and dark colour */
    private static function colors(mixed $color): array
    {
        if (is_array($color)) {
            return [self::colour($color['light'] ?? null), self::colour($color['dark'] ?? null)];
        }

        $single = self::colour($color);

        return [$single, $single];
    }

    private static function colour(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::COLOR_PATTERN, trim($value)) === 1 ? trim($value) : null;
    }

    private static function pixels(mixed $value, int $min, int $max): ?string
    {
        if ((! is_int($value) && ! (is_string($value) && preg_match('/^-?\d+$/', $value) === 1)) || (int) $value < $min || (int) $value > $max) {
            return null;
        }

        return ((int) $value).'px';
    }

    /** @param  array<string, string>  $declarations */
    private static function declarations(array $declarations): string
    {
        return implode(';', array_map(static fn (string $name, string $value): string => "{$name}:{$value}", array_keys($declarations), $declarations)).';';
    }
}
