<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Theme;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Contracts\TenantResolver;
use Entelechy\Architect\Support\Doctor\ThemeAuditor;
use Entelechy\Architect\Support\Theme\Theme;
use Entelechy\Architect\Support\Theme\Themes;
use Entelechy\Architect\Tenancy\TenantContext;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class ThemesTest extends TestCase
{
    /** @param  array<string, mixed>  $themes */
    private function themes(array $themes, ?string $default = null): Themes
    {
        config(['architect.themes' => $themes, 'architect.default_theme' => $default]);
        $registry = app(Themes::class);
        $registry->refresh();

        return $registry;
    }

    private function directive(): string
    {
        // A fresh template each time: a compiled copy of the plain directive could be left over from before it changed.
        return Blade::render('@architectStyles <!-- '.uniqid('', true).' -->');
    }

    public function test_the_proposed_config_works_as_written(): void
    {
        $themes = $this->themes(['default' => ['--arch-color-primary' => '#0ea5e9'], 'acme' => ['--arch-color-primary' => '#7c3aed']], 'acme');

        $this->assertSame(['default', 'acme'], array_keys($themes->all()));
        $this->assertSame('acme', $themes->activeName());
        $this->assertSame(':root,.light,[data-theme="light"]{--arch-color-primary:#7c3aed;--arch-theme-light-color-primary:#7c3aed;}.dark,[data-theme="dark"]{--arch-color-primary:#7c3aed;}', $this->css($themes));
    }

    private function css(Themes $themes): string
    {
        return preg_replace('/^<style[^>]*>|<\/style>$/', '', $themes->styleTag()->toHtml()) ?? '';
    }

    public function test_light_and_dark_can_differ(): void
    {
        $themes = $this->themes(['plain' => ['label' => 'Plain', 'light' => ['--arch-color-primary' => '#111111'], 'dark' => ['--arch-color-primary' => '#eeeeee', '--arch-color-surface' => '#000000']]], 'plain');

        $this->assertSame(':root,.light,[data-theme="light"]{--arch-color-primary:#111111;--arch-theme-light-color-primary:#111111;}.dark,[data-theme="dark"]{--arch-color-primary:#eeeeee;--arch-color-surface:#000000;}', $this->css($themes));
        $this->assertSame('Plain', $themes->get('plain')?->label);
    }

    public function test_primary_background_controls_use_the_theme_foreground_token(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertIsString($css);
        preg_match_all('/([^{}]+)\{([^{}]+)\}/', $css, $rules, PREG_SET_ORDER);

        foreach ($rules as [, $selector, $declarations]) {
            if (! str_contains($declarations, 'var(--arch-color-primary)')
                || ! preg_match('/background(?:-color)?:/', $declarations)) {
                continue;
            }

            $this->assertDoesNotMatchRegularExpression(
                '/(?:^|[;{\\s])color:\\s*#(?:fff|ffffff)\\b|text-white\\b/i',
                $declarations,
                trim($selector).' hardcodes white above a primary background.',
            );
        }
    }

    public function test_a_theme_with_only_a_dark_or_only_a_light_side(): void
    {
        $themes = $this->themes(['a' => ['light' => ['--arch-color-primary' => '#111111']], 'b' => ['dark' => ['--arch-color-primary' => '#eeeeee']]], 'a');

        $this->assertSame(':root,.light,[data-theme="light"]{--arch-color-primary:#111111;--arch-theme-light-color-primary:#111111;}', $this->css($themes));
        $themes = $this->themes(['b' => ['dark' => ['--arch-color-primary' => '#eeeeee']]], 'b');
        $this->assertSame('.dark,[data-theme="dark"]{--arch-color-primary:#eeeeee;}', $this->css($themes));
    }

    public function test_no_theme_means_no_style_element(): void
    {
        $this->assertSame('', $this->themes([])->styleTag()->toHtml());
        $this->assertSame('', $this->themes(['acme' => ['--arch-color-primary' => '#7c3aed']])->styleTag()->toHtml(), 'defined but not chosen');
    }

    public function test_the_directive_writes_the_theme_after_the_stylesheet(): void
    {
        $this->themes(['acme' => ['--arch-color-primary' => '#7c3aed']], 'acme');
        $html = $this->directive();

        $this->assertMatchesRegularExpression('/<link rel="stylesheet" href="[^"]*architect\.css[^"]*">.*<style id="architect-theme" data-arch-theme-name="acme">:root,\.light,\[data-theme="light"\]\{--arch-color-primary:#7c3aed;--arch-theme-light-color-primary:#7c3aed;\}/s', $html);

        $this->themes([]);
        $this->assertStringNotContainsString('architect-theme', $this->directive());
    }

    public function test_only_architect_variables_can_be_set(): void
    {
        $theme = Theme::fromConfig('x', ['--arch-color-primary' => '#7c3aed', '--evil' => 'red', 'color' => 'red', '--arch-' => '1', '--ARCH-color' => 'red', '--arch-a;b' => 'red', '--arch-x}' => 'red', '' => 'red']);

        $this->assertSame(['--arch-color-primary' => '#7c3aed'], $theme->light);
        $this->assertCount(7, $theme->problems);
    }

    public function test_values_that_could_break_out_of_the_stylesheet_are_dropped(): void
    {
        foreach ([
            'red; background: url(x)', 'red}body{display:none', '</style><script>alert(1)</script>', 'url(https://evil.example/x)', 'URL(x)', 'image-set(x 1x)',
            'expression(alert(1))', 'red /* c */', '@import "x"', 'a\\b', "red\nblue", 'attr(x)', 'env(x)', "'unbalanced", '"unbalanced', 'rgb(1,2,3', '', '   ', str_repeat('a', 201), 'red !important', 'x<y',
            ['array'], null, true,
        ] as $bad) {
            $theme = Theme::fromConfig('x', ['--arch-color-primary' => $bad]);

            $this->assertSame([], $theme->light, var_export($bad, true));
            $this->assertNotSame([], $theme->problems);
        }
    }

    public function test_ordinary_values_are_accepted(): void
    {
        $values = [
            '#7c3aed', '#7c3aed80', 'rgb(124 58 237 / 0.5)', 'rgba(0, 0, 0, 0.1)', 'hsl(262 83% 58%)', 'var(--arch-color-info)', '0.5rem', '12px', '9999px', '1.25',
            '0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1)', "'Inter', ui-sans-serif, system-ui, sans-serif", '"Cascadia Code", monospace', 'cubic-bezier(0.4, 0, 0.2, 1)',
            'color-mix(in srgb, var(--arch-color-primary) 20%, white)', '150ms ease', 700,
        ];

        foreach ($values as $value) {
            $this->assertSame([(string) $value], array_values(Theme::fromConfig('x', ['--arch-token' => $value])->light), (string) $value);
        }
    }

    public function test_a_bad_entry_does_not_spoil_the_good_ones(): void
    {
        $theme = Theme::fromConfig('x', ['--arch-color-primary' => '#7c3aed', '--arch-color-danger' => 'url(x)', '--arch-radius-md' => '2px']);

        $this->assertSame(['--arch-color-primary' => '#7c3aed', '--arch-radius-md' => '2px'], $theme->light);
    }

    public function test_the_label_is_plain_text(): void
    {
        $this->assertSame('Acmealert(1)', Theme::fromConfig('a', ['label' => 'Acme<script>alert(1)</script>', 'light' => []])->label);
        $this->assertSame('a', Theme::fromConfig('a', ['light' => []])->label);
    }

    public function test_theme_names_are_a_closed_pattern(): void
    {
        foreach (['acme', 'acme-2', 'a_b', '9lives', 'x'] as $name) {
            $this->assertTrue(Theme::validName($name), $name);
        }

        foreach (['', 'Acme', 'a b', 'a"b', 'a]b', '-a', '_a', str_repeat('a', 41), 'a.b', "acme\n", 5, null, '"><x>'] as $name) {
            $this->assertFalse(Theme::validName($name), var_export($name, true));
        }

        $themes = $this->themes(['Bad Name' => ['--arch-color-primary' => 'red'], 'good' => ['--arch-color-primary' => 'red']]);
        $this->assertSame(['good'], array_keys($themes->all()));
    }

    public function test_the_stylesheet_cannot_be_closed_early_through_any_theme_field(): void
    {
        $themes = $this->themes(['acme' => ['label' => '</style><script>x</script>', 'light' => ['--arch-color-primary' => '</style><script>x</script>']]], 'acme');

        $this->assertStringNotContainsString('<script>', $themes->styleTag()->toHtml());
        $this->assertSame('', $this->css($themes));
    }

    // ── Which theme is in force ─────────────────────────────────────────────

    public function test_the_default_theme_applies_when_nothing_else_chooses(): void
    {
        $themes = $this->themes(['a' => ['--arch-color-primary' => '#111111'], 'b' => ['--arch-color-primary' => '#222222']], 'b');

        $this->assertSame('b', $themes->activeName());
        $this->assertSame('b', Architect::activeTheme());
    }

    public function test_use_theme_wins_for_the_request(): void
    {
        $themes = $this->themes(['a' => ['--arch-color-primary' => '#111111'], 'b' => ['--arch-color-primary' => '#222222']], 'a');
        Architect::resolveThemeUsing(fn () => 'a');
        Architect::useTheme('b');

        $this->assertSame('b', $themes->activeName());
    }

    public function test_use_theme_refuses_an_unknown_theme(): void
    {
        $this->themes(['a' => ['--arch-color-primary' => '#111111']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("There is no theme named 'nope'. Defined: a.");

        Architect::useTheme('nope');
    }

    public function test_the_resolver_receives_the_user_and_beats_the_tenant_and_the_default(): void
    {
        $themes = $this->themes(['a' => ['--arch-color-primary' => '#111111'], 'b' => ['--arch-color-primary' => '#222222'], 'c' => ['--arch-color-primary' => '#333333']], 'a');
        $this->app->bind(TenantResolver::class, fn () => new class implements TenantResolver
        {
            public function resolve(): TenantContext
            {
                return new TenantContext('t1', null, ['theme' => 'b']);
            }
        });
        $seen = [];

        $themes->resolveUsing(function (?Authenticatable $user) use (&$seen) {
            $seen[] = $user;

            return 'c';
        });

        $this->assertSame('c', $themes->activeName());
        $this->assertSame([null], $seen, 'a guest is passed as null');
    }

    public function test_the_tenant_decides_when_the_resolver_does_not(): void
    {
        $themes = $this->themes(['a' => ['--arch-color-primary' => '#111111'], 'b' => ['--arch-color-primary' => '#222222']], 'a');
        $this->app->bind(TenantResolver::class, fn () => new class implements TenantResolver
        {
            public function resolve(): TenantContext
            {
                return new TenantContext('t1', null, ['theme' => 'b']);
            }
        });

        $this->assertSame('b', $themes->activeName());
        $themes->resolveUsing(fn () => null);
        $this->assertSame('b', $themes->activeName(), 'null falls through to the tenant');
    }

    public function test_a_name_that_is_not_a_theme_falls_through_instead_of_choosing_css(): void
    {
        $themes = $this->themes(['a' => ['--arch-color-primary' => '#111111']], 'a');

        foreach (['nope', '', '</style><script>', 5, ['a'], true] as $stale) {
            $themes->resolveUsing(fn () => $stale);
            $this->assertSame('a', $themes->activeName(), var_export($stale, true));
        }
    }

    public function test_a_broken_tenant_resolver_does_not_break_the_page(): void
    {
        $themes = $this->themes(['a' => ['--arch-color-primary' => '#111111']], 'a');
        $this->app->bind(TenantResolver::class, fn () => throw new \RuntimeException('no tenant'));

        $this->assertSame('a', $themes->activeName());
    }

    public function test_the_choice_is_per_request_not_remembered(): void
    {
        $themes = $this->themes(['a' => ['--arch-color-primary' => '#111111'], 'b' => ['--arch-color-primary' => '#222222']]);
        Architect::useTheme('b');
        $this->assertSame('b', $themes->activeName());

        $this->app->instance('request', Request::create('/next'));
        $this->assertNull($themes->activeName());
    }

    // ── Scoped themes ───────────────────────────────────────────────────────

    public function test_a_theme_can_be_scoped_to_part_of_a_page(): void
    {
        $this->themes(['reports' => ['light' => ['--arch-color-primary' => '#0f766e'], 'dark' => ['--arch-color-primary' => '#5eead4']]]);
        $html = Blade::render('<x-architect::theme name="reports" class="mine" id="r"><x-architect::button>Go</x-architect::button></x-architect::theme>');

        $this->assertStringContainsString('<style data-arch-theme-scope="reports">[data-arch-theme="reports"],[data-arch-theme="reports"] :where(.light,[data-theme="light"]){--arch-color-primary:#0f766e;--arch-theme-light-color-primary:#0f766e;}[data-arch-theme="reports"]:is(.dark,[data-theme="dark"]),[data-arch-theme="reports"] :where(.dark,[data-theme="dark"]),:is(.dark,[data-theme="dark"]) [data-arch-theme="reports"]:not(.light,[data-theme="light"]):not(.light *,[data-theme="light"] *){--arch-color-primary:#5eead4;}</style>', $html);
        $this->assertMatchesRegularExpression('/<div data-arch-theme="reports"[^>]*class="mine"[^>]*id="r"[^>]*>/', $html);
        $this->assertStringContainsString('Go', $html);
    }

    public function test_a_scoped_theme_writes_its_style_once_per_request(): void
    {
        $this->themes(['reports' => ['--arch-color-primary' => '#0f766e']]);
        $html = Blade::render('<x-architect::theme name="reports">a</x-architect::theme><x-architect::theme name="reports">b</x-architect::theme>');

        $this->assertSame(1, substr_count($html, '<style data-arch-theme-scope'));
        $this->assertSame(2, substr_count($html, '<div data-arch-theme="reports"'));
    }

    public function test_a_scoped_unknown_theme_is_loud_in_debug_and_plain_in_production(): void
    {
        $this->themes([]);
        config(['app.debug' => false]);
        $html = Blade::render('<x-architect::theme name="nope">kept</x-architect::theme>');

        $this->assertStringContainsString('kept', $html);
        $this->assertStringNotContainsString('<style', $html);

        config(['app.debug' => true]);
        $this->expectException(ViewException::class);
        Blade::render('<x-architect::theme name="nope">x</x-architect::theme>');
    }

    public function test_the_scope_name_and_tag_cannot_inject_markup(): void
    {
        $this->themes(['ok' => ['--arch-color-primary' => '#111111']]);
        config(['app.debug' => false]);

        $html = Blade::render('<x-architect::theme name="ok" tag="script">x</x-architect::theme>');
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('<div data-arch-theme="ok"', $html);

        $html = Blade::render('<x-architect::theme name=\'"><script>alert(1)</script>\'>x</x-architect::theme>');
        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }

    public function test_it_works_with_the_other_helpers(): void
    {
        $this->themes(['reports' => ['--arch-color-primary' => '#0f766e']]);
        $html = Blade::render('<x-architect::theme name="reports" padding="md" background="surface-alt" :visible="true">x</x-architect::theme>'.'<x-architect::theme name="reports" :visible="false">hidden</x-architect::theme>');

        $this->assertStringContainsString('data-arch-p="md"', $html);
        $this->assertStringContainsString('data-arch-bg="surface-alt"', $html);
        $this->assertStringNotContainsString('hidden', $html);
    }

    // ── Doctor ──────────────────────────────────────────────────────────────

    public function test_the_doctor_reports_what_is_ignored(): void
    {
        $this->themes([
            'good' => ['--arch-color-primary' => '#111111'],
            'Bad Name' => ['--arch-color-primary' => 'red'],
            'evil' => ['--arch-color-primary' => 'url(x)', '--other' => '1'],
            'empty' => [],
            'nope' => 'string',
            'mixed' => ['light' => ['--arch-color-primary' => '#111111'], 'extra' => '1'],
        ], 'missing');
        $findings = implode("\n", (new ThemeAuditor)->findings());

        $this->assertStringContainsString('Bad Name is ignored', $findings);
        $this->assertStringContainsString('architect.themes.evil.--arch-color-primary is ignored', $findings);
        $this->assertStringContainsString('architect.themes.evil.--other is ignored', $findings);
        $this->assertStringContainsString('architect.themes.evil has no usable variables', $findings);
        $this->assertStringContainsString('architect.themes.empty has no usable variables', $findings);
        $this->assertStringContainsString('architect.themes.nope must be an array', $findings);
        $this->assertStringContainsString('architect.themes.mixed.extra is ignored', $findings);
        $this->assertStringContainsString('architect.default_theme names a theme that is not defined', $findings);
        $this->assertStringNotContainsString('architect.themes.good', $findings);
    }

    public function test_a_clean_config_has_no_findings(): void
    {
        $this->themes(['acme' => ['--arch-color-primary' => '#7c3aed']], 'acme');

        $this->assertSame([], (new ThemeAuditor)->findings());
        $this->themes([]);
        $this->assertSame([], (new ThemeAuditor)->findings());
    }

    public function test_the_shipped_config_defines_no_themes_by_default(): void
    {
        $config = require __DIR__.'/../../../config/architect.php';

        $this->assertSame([], $config['themes']);
        $this->assertNull($config['default_theme']);
    }
}
