<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Theme;

/**
 * One named visual theme: a set of `--arch-*` custom properties for the light appearance and one for the dark.
 *
 * Config accepts two shapes:
 *
 *   'acme' => ['--arch-color-primary' => '#7c3aed']                      // the same properties in light and dark
 *   'acme' => ['label' => 'Acme', 'light' => [...], 'dark' => [...]]    // different ones per appearance
 *
 * Everything that ends up in the stylesheet is checked here. A property name must be an Architect token
 * (`--arch-…`), and a value must be a plain CSS value: it may not contain anything that could end the declaration or
 * the stylesheet (`;`, braces, `<`, `\`, comments, `@`), load something (`url(`, `image-set(`, `expression(`), or be
 * unbalanced in its quotes. Entries that fail are dropped and listed in problems().
 */
final class Theme
{
    public const NAME_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,39}$/D';

    private const PROPERTY_PATTERN = '/^--arch-[a-z0-9]+(-[a-z0-9]+)*$/D';

    private const VALUE_PATTERN = '/^[A-Za-z0-9#%.,() \/+_\'"-]{1,200}$/D';

    private const FORBIDDEN = ['url(', 'image-set(', 'expression(', 'javascript:', 'attr(', 'env(', '@import', '/*', '*/'];

    /**
     * @param  array<string, string>  $light
     * @param  array<string, string>  $dark
     * @param  list<string>  $problems
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly array $light,
        public readonly array $dark,
        public readonly array $problems = [],
    ) {}

    public static function validName(mixed $name): bool
    {
        return is_string($name) && preg_match(self::NAME_PATTERN, $name) === 1;
    }

    public static function fromConfig(string $name, mixed $config): self
    {
        $problems = [];

        if (! is_array($config)) {
            return new self($name, $name, [], [], ["architect.themes.{$name} must be an array of CSS variables."]);
        }

        $structured = array_key_exists('light', $config) || array_key_exists('dark', $config) || array_key_exists('label', $config);
        $label = is_string($config['label'] ?? null) && $config['label'] !== '' ? mb_substr(strip_tags($config['label']), 0, 60) : $name;

        if ($structured) {
            $stray = array_diff(array_keys($config), ['label', 'light', 'dark']);

            foreach ($stray as $key) {
                $problems[] = "architect.themes.{$name}.{$key} is ignored: a theme with 'light'/'dark' keeps its variables inside them.";
            }

            [$light, $lightProblems] = self::clean($config['light'] ?? [], "architect.themes.{$name}.light");
            [$dark, $darkProblems] = self::clean($config['dark'] ?? [], "architect.themes.{$name}.dark");

            return new self($name, $label, $light, $dark, [...$problems, ...$lightProblems, ...$darkProblems]);
        }

        [$vars, $problems] = self::clean($config, "architect.themes.{$name}");

        return new self($name, $label, $vars, $vars, $problems);
    }

    /**
     * @return array{0: array<string, string>, 1: list<string>} the usable variables, and what was dropped and why
     */
    public static function clean(mixed $variables, string $where): array
    {
        $clean = [];
        $problems = [];

        if (! is_array($variables)) {
            return [[], ["{$where} must be an array of CSS variables."]];
        }

        foreach ($variables as $property => $value) {
            $property = (string) $property;

            if (preg_match(self::PROPERTY_PATTERN, $property) !== 1) {
                $problems[] = "{$where}.{$property} is ignored: only --arch-* variables can be set.";

                continue;
            }

            $value = is_int($value) || is_float($value) ? (string) $value : $value;

            if (! is_string($value) || ! self::safeValue(trim($value))) {
                $problems[] = "{$where}.{$property} is ignored: the value is not a plain CSS value.";

                continue;
            }

            $clean[$property] = trim($value);
        }

        return [$clean, $problems];
    }

    public static function safeValue(string $value): bool
    {
        if ($value === '' || preg_match(self::VALUE_PATTERN, $value) !== 1) {
            return false;
        }

        $lower = strtolower($value);

        foreach (self::FORBIDDEN as $needle) {
            if (str_contains($lower, $needle)) {
                return false;
            }
        }

        return substr_count($value, "'") % 2 === 0 && substr_count($value, '"') % 2 === 0
            && substr_count($value, '(') === substr_count($value, ')');
    }

    public function isEmpty(): bool
    {
        return $this->light === [] && $this->dark === [];
    }

    /**
     * The rules for this theme: `$light` as the base selector, `$dark` for the dark appearance.
     */
    public function css(string $lightSelector, string $darkSelector): string
    {
        $css = '';

        if ($this->light !== []) {
            $light = $this->light;
            foreach ($this->light as $property => $value) {
                $light[self::lightAlias($property)] = $value;
            }
            $css .= $lightSelector.'{'.self::declarations($light).'}';
        }

        if ($this->dark !== []) {
            $css .= $darkSelector.'{'.self::declarations($this->dark).'}';
        }

        return $css;
    }

    private static function lightAlias(string $property): string
    {
        return '--arch-theme-light-'.substr($property, strlen('--arch-'));
    }

    /** @param  array<string, string>  $variables */
    private static function declarations(array $variables): string
    {
        return implode(';', array_map(static fn (string $property, string $value): string => "{$property}:{$value}", array_keys($variables), $variables)).';';
    }
}
