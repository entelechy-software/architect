<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use BaconQrCode\Exception\WriterException;
use Entelechy\Architect\Elemental\CodeGlyph;
use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

final class CodeGlyphTest extends TestCase
{
    public function test_it_generates_a_labeled_svg_with_configured_size_and_colors(): void
    {
        $html = Blade::render('<x-architect::code-glyph value="Hello" label="Example code" :size="320" foreground="#112233" background="#ffffff" correction="H" />');
        self::assertMatchesRegularExpression('/src="data:image\/svg\+xml;base64,([^"]+)"/', $html);
        preg_match('/src="data:image\/svg\+xml;base64,([^"]+)"/', $html, $matches);
        $svg = base64_decode($matches[1], true);
        self::assertIsString($svg);
        self::assertStringContainsString('<svg', $svg);
        self::assertStringContainsString('width="320"', $svg);
        self::assertStringContainsString('fill="#112233"', $svg);
        self::assertStringContainsString('alt="Example code"', $html);
        self::assertContains('<x-architect::code-glyph>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_invalid_values_options_and_low_contrast_colors_fail_explicitly(): void
    {
        foreach ([
            '<x-architect::code-glyph value="" label="Code" />',
            '<x-architect::code-glyph value="Test" label="" />',
            '<x-architect::code-glyph value="Test" label="Code" :size="159" />',
            '<x-architect::code-glyph value="Test" label="Code" correction="Z" />',
            '<x-architect::code-glyph value="Test" label="Code" foreground="red" />',
            '<x-architect::code-glyph value="Test" label="Code" foreground="#aaaaaa" />',
            '<x-architect::code-glyph value="Test" label="Code" foreground="#ffffff" background="#000000" />',
        ] as $template) {
            try {
                Blade::render($template);
                self::fail('Invalid code glyph option must be rejected.');
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause instanceof ViewException && $cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                self::assertInstanceOf(InvalidArgumentException::class, $cause);
            }
        }
    }

    public function test_dense_codes_require_a_larger_display_size(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CodeGlyph::svgDataUri(str_repeat('x', 500), 160, '#000000', '#ffffff', 'H');
    }

    public function test_invalid_utf8_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CodeGlyph::svgDataUri("\xff", 256, '#000000', '#ffffff', 'M');
    }

    public function test_over_capacity_data_fails_explicitly(): void
    {
        $this->expectException(WriterException::class);
        CodeGlyph::svgDataUri(str_repeat('x', 5000), 1024, '#000000', '#ffffff', 'H');
    }
}
