<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Content\Entries\ImageEntry;
use Entelechy\Architect\Elemental\Picture;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class PictureTest extends TestCase
{
    public function test_a_picture_without_sources_is_a_plain_img(): void
    {
        $html = Picture::make('/a.jpg')->alt('A')->render();

        $this->assertStringNotContainsString('<picture', $html);
        $this->assertStringContainsString('<img src="/a.jpg"', $html);
        $this->assertStringContainsString('alt="A"', $html);
    }

    public function test_sources_render_in_order_ahead_of_the_fallback_img(): void
    {
        $html = Picture::make('/hero.jpg')->alt('Hero')
            ->source('/hero-s.webp', media: '(max-width: 640px)', type: 'image/webp')
            ->source('/hero.webp', type: 'image/webp', sizes: '100vw', width: 1200, height: 630)
            ->render();

        $this->assertSame(1, substr_count($html, '<picture'));
        $this->assertSame(2, substr_count($html, '<source'));
        $this->assertSame(1, substr_count($html, '<img'));
        $this->assertLessThan(strpos($html, '/hero.webp'), strpos($html, '/hero-s.webp'));
        $this->assertLessThan(strpos($html, '<img'), strpos($html, '/hero.webp'));
        $this->assertStringContainsString('media="(max-width: 640px)"', $html);
        $this->assertStringContainsString('type="image/webp"', $html);
        $this->assertStringContainsString('sizes="100vw"', $html);
        $this->assertStringEndsWith('</picture>', trim($html));
    }

    public function test_sources_accepts_an_array_of_entries_and_rejects_typos(): void
    {
        $picture = Picture::make('/a.jpg')->sources([
            ['srcset' => '/a-s.jpg', 'media' => '(max-width: 600px)'],
            ['srcset' => '/a.webp', 'type' => 'image/webp'],
        ]);

        $this->assertCount(2, $picture->getSources());

        $this->expectException(InvalidArgumentException::class);
        Picture::make('/a.jpg')->sources([['srcset' => '/a.jpg', 'mediaa' => 'x']]);
    }

    public function test_invalid_sources_are_rejected(): void
    {
        foreach ([
            fn () => Picture::make('/a.jpg')->source(' '),
            fn () => Picture::make('/a.jpg')->source('/a.jpg', media: ''),
            fn () => Picture::make('/a.jpg')->source('/a.jpg', type: 'text/html'),
            fn () => Picture::make('/a.jpg')->source('/a.jpg', width: 0),
            fn () => Picture::make('/a.jpg')->sources([['media' => 'x']]),
            fn () => Picture::make('  '),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_alt_is_required_unless_decorative(): void
    {
        $this->assertStringContainsString('alt=""', Picture::make('/a.jpg')->decorative()->render());
        $this->assertStringContainsString('alt=""', Picture::make('/a.jpg')->alt('')->render());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('needs alt text');
        Picture::make('/a.jpg')->render();
    }

    public function test_setting_alt_after_decorative_makes_it_meaningful_again(): void
    {
        $html = Picture::make('/a.jpg')->decorative()->alt('Now described')->render();

        $this->assertStringContainsString('alt="Now described"', $html);
    }

    public function test_loading_decoding_and_priority_are_validated_and_rendered(): void
    {
        $html = Picture::make('/a.jpg')->alt('A')->lazy()->decoding('async')->priority('high')->render();

        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('decoding="async"', $html);
        $this->assertStringContainsString('fetchpriority="high"', $html);
        $this->assertStringContainsString('loading="eager"', Picture::make('/a.jpg')->alt('A')->lazy(false)->render());
        $this->assertStringNotContainsString('loading=', Picture::make('/a.jpg')->alt('A')->render());

        foreach ([
            fn () => Picture::make('/a.jpg')->loading('auto'),
            fn () => Picture::make('/a.jpg')->decoding('fast'),
            fn () => Picture::make('/a.jpg')->priority('urgent'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_dimensions_are_rendered_and_must_be_positive(): void
    {
        $html = Picture::make('/a.jpg')->alt('A')->dimensions(1200, 630)->render();

        $this->assertStringContainsString('width="1200"', $html);
        $this->assertStringContainsString('height="630"', $html);

        $this->expectException(InvalidArgumentException::class);
        Picture::make('/a.jpg')->dimensions(0, 10);
    }

    public function test_responsive_sets_srcset_and_sizes_on_the_img(): void
    {
        $html = Picture::make('/a.jpg')->alt('A')->responsive('/a-480.jpg 480w, /a-960.jpg 960w', '(max-width: 600px) 480px, 960px')->render();

        $this->assertStringContainsString('srcset="/a-480.jpg 480w, /a-960.jpg 960w"', $html);
        $this->assertStringContainsString('sizes="(max-width: 600px) 480px, 960px"', $html);
    }

    public function test_every_value_is_escaped(): void
    {
        $html = Picture::make('/a.jpg?x="><script>alert(1)</script>')
            ->alt('"><img src=x onerror=alert(1)>')
            ->source('/s.jpg" onerror="alert(1)', media: '(a)"><script>')
            ->class('x" onmouseover="alert(1)')
            ->attributes(['data-x' => '"><script>'])
            ->render();

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('" onerror="', $html);
        $this->assertStringNotContainsString('" onmouseover="', $html);
    }

    public function test_extra_attributes_are_rendered_but_handlers_and_managed_ones_are_refused(): void
    {
        $html = Picture::make('/a.jpg')->alt('A')->attributes(['data-test' => 'hero', 'draggable' => 'false', 'hidden' => true])->render();

        $this->assertStringContainsString('data-test="hero"', $html);
        $this->assertStringContainsString('draggable="false"', $html);
        $this->assertMatchesRegularExpression('/\shidden[\s>]/', $html);

        foreach (['onerror', 'onclick', 'src', 'alt', 'class', 'bad name', '"x'] as $name) {
            try {
                Picture::make('/a.jpg')->attributes([$name => 'x']);
                $this->fail("Expected '{$name}' to be refused.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_fallback_wires_the_alpine_component_only_when_set(): void
    {
        $this->assertStringNotContainsString('architectPicture', Picture::make('/a.jpg')->alt('A')->render());

        $html = Picture::make('/a.jpg')->alt('A')->fallback('/missing.png')->render();

        $this->assertStringContainsString('x-data="architectPicture(', $html);
        $this->assertStringContainsString('/missing.png', $html);
    }

    public function test_the_builder_is_immutable(): void
    {
        $base = Picture::make('/a.jpg')->alt('A');
        $configured = $base->source('/a.webp')->lazy()->class('x')->pictureClass('y');

        $this->assertFalse($base->hasSources());
        $this->assertNull($base->getLoading());
        $this->assertNull($base->getClass());
        $this->assertTrue($configured->hasSources());
        $this->assertSame('lazy', $configured->getLoading());
    }

    public function test_it_is_available_from_the_architect_facade_and_echoes_as_html(): void
    {
        $picture = Architect::picture('/a.jpg')->alt('A');

        $this->assertInstanceOf(Picture::class, $picture);
        $this->assertStringContainsString('<img', Blade::render('{{ $p }}', ['p' => $picture]));
    }

    public function test_the_blade_component_renders_a_picture(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::picture src="/hero.jpg" alt="Hero" :width="1200" :height="630" loading="lazy" class="rounded" data-test="hero"
                :sources="[['srcset' => '/hero-s.webp', 'media' => '(max-width: 640px)', 'type' => 'image/webp']]" />
            BLADE);

        $this->assertStringContainsString('<picture', $html);
        $this->assertStringContainsString('media="(max-width: 640px)"', $html);
        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('width="1200"', $html);
        $this->assertMatchesRegularExpression('/class="arch-picture__img rounded"/', $html);
        $this->assertStringContainsString('data-test="hero"', $html);
    }

    public function test_the_blade_component_supports_decorative_and_requires_alt_otherwise(): void
    {
        $this->assertStringContainsString('alt=""', Blade::render('<x-architect::picture src="/a.jpg" decorative />'));

        // Thrown while a view renders, so Laravel wraps it in a ViewException that keeps the message.
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('needs alt text');
        Blade::render('<x-architect::picture src="/a.jpg" />');
    }

    public function test_image_entry_without_sources_still_renders_a_plain_img(): void
    {
        $html = $this->renderEntry(ImageEntry::make('avatar')->label('Avatar')->width(48)->height(48)->rounded(), ['avatar' => '/me.png']);

        $this->assertStringNotContainsString('<picture', $html);
        $this->assertStringContainsString('src="/me.png"', $html);
        $this->assertStringContainsString('alt="Avatar"', $html);
        $this->assertStringContainsString('width="48"', $html);
        $this->assertStringContainsString('height="48"', $html);
        $this->assertStringContainsString('data-rounded="true"', $html);
        $this->assertStringContainsString('arch-entry__image', $html);
    }

    public function test_image_entry_renders_sources_and_lazy_loading(): void
    {
        $entry = ImageEntry::make('cover')->label('Cover')
            ->sources([['srcset' => '/cover.webp', 'type' => 'image/webp']])
            ->lazy();

        $html = $this->renderEntry($entry, ['cover' => '/cover.jpg']);

        $this->assertStringContainsString('<picture', $html);
        $this->assertStringContainsString('srcset="/cover.webp"', $html);
        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('src="/cover.jpg"', $html);
    }

    public function test_image_entry_uses_its_label_as_alt_and_falls_back_then_shows_a_placeholder(): void
    {
        $this->assertStringContainsString('alt="Cover Image"', $this->renderEntry(ImageEntry::make('cover_image'), ['cover_image' => '/a.png']));
        $this->assertStringContainsString('src="/none.png"', $this->renderEntry(ImageEntry::make('x')->fallback('/none.png'), ['x' => null]));
        $this->assertStringContainsString('arch-entry__placeholder', $this->renderEntry(ImageEntry::make('x'), ['x' => null]));
    }

    /** @param  array<string, mixed>  $record */
    private function renderEntry(ImageEntry $entry, array $record): string
    {
        return view($entry->getViewName(), ['entry' => $entry, 'record' => (object) $record])->render();
    }
}
