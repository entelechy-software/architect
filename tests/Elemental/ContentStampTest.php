<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

final class ContentStampTest extends TestCase
{
    public function test_text_stamp_is_escaped_and_preserves_interactive_content(): void
    {
        $html = Blade::render('<x-architect::content-stamp name="draft" :text="$text" :opacity="25" :spacing="180" direction="descending"><button>Review</button></x-architect::content-stamp>', ['text' => 'Draft <unsafe>']);
        self::assertStringContainsString('Draft &lt;unsafe&gt;', $html);
        self::assertStringContainsString('patternTransform="rotate(25)"', $html);
        self::assertStringContainsString('opacity="0.25"', $html);
        self::assertStringContainsString('width="180" height="180"', $html);
        self::assertStringContainsString('<button>Review</button>', $html);
        self::assertStringContainsString('aria-hidden="true"', $html);
        self::assertContains('<x-architect::content-stamp>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_image_stamp_provides_failure_feedback(): void
    {
        $html = Blade::render('<x-architect::content-stamp name="logo" image="/logo.svg">Content</x-architect::content-stamp>');
        self::assertStringContainsString('x-bind:href=', $html);
        self::assertStringContainsString('/logo.svg', $html);
        self::assertStringContainsString('x-on:error="failed = true"', $html);
        self::assertStringContainsString('The content stamp image could not be loaded.', $html);
    }

    public function test_invalid_options_are_rejected(): void
    {
        foreach ([
            '<x-architect::content-stamp name="bad name" text="Draft" />',
            '<x-architect::content-stamp name="draft" />',
            '<x-architect::content-stamp name="draft" text="Draft" image="/logo.svg" />',
            '<x-architect::content-stamp name="draft" image="javascript:alert(1)" />',
            '<x-architect::content-stamp name="draft" image="//example.com/image.png" />',
            '<x-architect::content-stamp name="draft" text="Draft" :opacity="0" />',
            '<x-architect::content-stamp name="draft" text="Draft" :spacing="79" />',
            '<x-architect::content-stamp name="draft" text="Draft" direction="diagonal" />',
        ] as $template) {
            try {
                Blade::render($template);
                self::fail('Invalid content stamp option must be rejected.');
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause instanceof ViewException && $cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                self::assertInstanceOf(InvalidArgumentException::class, $cause);
            }
        }
    }
}
