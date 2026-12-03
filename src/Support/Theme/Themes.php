<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Theme;

use Closure;
use Entelechy\Architect\Contracts\TenantResolver;
use Entelechy\Architect\Support\ArchitectUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Throwable;

/**
 * The named themes of the application and which one is in force.
 *
 * Themes are defined in `config('architect.themes')`. The one in force, if any, is the first of:
 *
 *   1. `Architect::useTheme('acme')`, set for the current request;
 *   2. what the callback given to `Architect::resolveThemeUsing(fn (?Authenticatable $user) => …)` returns;
 *   3. the `theme` the TenantResolver put in its TenantContext metadata;
 *   4. `config('architect.default_theme')`.
 *
 * A name that is not a defined theme counts as no choice, so a stale value in a tenant or user record falls through to
 * the next source rather than breaking a page. The names a person or tenant record supplies can therefore never choose
 * CSS: only the config does.
 *
 * @architectStyles writes the theme in force as one <style> element after the stylesheet link; <x-architect::theme> scopes
 * a theme to a part of a page.
 */
final class Themes
{
    private const REQUEST_KEY = 'architect.theme';

    private const EMITTED_KEY = 'architect.theme.emitted';

    private ?Closure $resolver = null;

    /** @var array<string, Theme>|null */
    private ?array $themes = null;

    /** @return array<string, Theme> every valid theme in the config, by name */
    public function all(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }

        $themes = [];
        $config = config('architect.themes', []);

        foreach (is_array($config) ? $config : [] as $name => $definition) {
            if (Theme::validName($name)) {
                $themes[$name] = Theme::fromConfig($name, $definition);
            }
        }

        return $this->themes = $themes;
    }

    /** Forgets the parsed config, for when it changes at run time (tests). */
    public function refresh(): void
    {
        $this->themes = null;
    }

    public function get(string $name): ?Theme
    {
        return $this->all()[$name] ?? null;
    }

    /** Sets the theme for the rest of the current request. */
    public function use(string $name): void
    {
        if ($this->get($name) === null) {
            throw new InvalidArgumentException("There is no theme named '{$name}'. Defined: ".(implode(', ', array_keys($this->all())) ?: '(none)').'.');
        }

        request()->attributes->set(self::REQUEST_KEY, $name);
    }

    /**
     * Decides the theme from the signed-in user, for each request: a column on the user, a tenant, a preference.
     *
     * @param  Closure(?Authenticatable): (string|null)  $resolver
     */
    public function resolveUsing(Closure $resolver): void
    {
        $this->resolver = $resolver;
    }

    public function activeName(): ?string
    {
        $candidates = [
            fn (): mixed => request()->attributes->get(self::REQUEST_KEY),
            fn (): mixed => $this->resolver !== null ? ($this->resolver)(ArchitectUser::current()) : null,
            fn (): mixed => $this->tenantTheme(),
            fn (): mixed => config('architect.default_theme'),
        ];

        foreach ($candidates as $candidate) {
            $name = $candidate();

            if (is_string($name) && $this->get($name) !== null) {
                return $name;
            }
        }

        return null;
    }

    public function active(): ?Theme
    {
        $name = $this->activeName();

        return $name === null ? null : $this->get($name);
    }

    /** The `<style>` that applies the theme in force to the whole page, or nothing when there is none. */
    public function styleTag(): HtmlString
    {
        $theme = $this->active();

        if ($theme === null || $theme->isEmpty()) {
            return new HtmlString('');
        }

        $css = $theme->css(':root,.light,[data-theme="light"]', '.dark,[data-theme="dark"]');

        return new HtmlString('<style id="architect-theme" data-arch-theme-name="'.e($theme->name).'">'.$css.'</style>');
    }

    /**
     * The `<style>` for a theme scoped to `[data-arch-theme="name"]`, the first time it is asked for in a request; empty after that.
     *
     * @throws InvalidArgumentException when debugging and the theme is not defined
     */
    public function scopedStyleTag(string $name): HtmlString
    {
        $theme = $this->get($name);

        if ($theme === null) {
            if (config('app.debug')) {
                throw new InvalidArgumentException("There is no theme named '{$name}'.");
            }

            return new HtmlString('');
        }

        $emitted = (array) request()->attributes->get(self::EMITTED_KEY, []);

        if (in_array($name, $emitted, true) || $theme->isEmpty()) {
            return new HtmlString('');
        }

        request()->attributes->set(self::EMITTED_KEY, [...$emitted, $name]);
        $selector = '[data-arch-theme="'.$name.'"]';
        $lightSelector = $selector.','.$selector.' :where(.light,[data-theme="light"])';
        $darkSelector = $selector.':is(.dark,[data-theme="dark"]),'
            .$selector.' :where(.dark,[data-theme="dark"]),'
            .':is(.dark,[data-theme="dark"]) '.$selector.':not(.light,[data-theme="light"]):not(.light *,[data-theme="light"] *)';
        $css = $theme->css($lightSelector, $darkSelector);

        return new HtmlString('<style data-arch-theme-scope="'.e($name).'">'.$css.'</style>');
    }

    /**
     * Problems in the config, for `architect:doctor`.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];
        $config = config('architect.themes', []);

        if (! is_array($config)) {
            return ['architect.themes must be an array of named themes.'];
        }

        foreach ($config as $name => $_) {
            if (! Theme::validName($name)) {
                $problems[] = 'architect.themes.'.$name.' is ignored: a theme name is lowercase letters, digits, - and _ (up to 40 characters).';
            }
        }

        foreach ($this->all() as $theme) {
            array_push($problems, ...$theme->problems);

            if ($theme->isEmpty()) {
                $problems[] = "architect.themes.{$theme->name} has no usable variables, so it changes nothing.";
            }
        }

        $default = config('architect.default_theme');

        if ($default !== null && (! is_string($default) || $this->get($default) === null)) {
            $problems[] = 'architect.default_theme names a theme that is not defined in architect.themes; no theme is applied by default.';
        }

        return $problems;
    }

    private function tenantTheme(): mixed
    {
        try {
            return app(TenantResolver::class)->resolve()->metadata['theme'] ?? null;
        } catch (Throwable) {
            return null;
        }
    }
}
