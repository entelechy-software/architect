<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

final class EdgeGlowTest extends TestCase
{
    public function test_it_wraps_interactive_content_without_hiding_it_and_accepts_configuration(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::edge-glow color="success" :width="3" :duration="2500" id="highlight">
                <button type="button">Continue</button>
            </x-architect::edge-glow>
            BLADE);

        self::assertStringContainsString('id="highlight"', $html);
        self::assertStringContainsString('data-color="success"', $html);
        self::assertStringContainsString('data-animate="true"', $html);
        self::assertStringContainsString('--arch-edge-glow-width: 3px', $html);
        self::assertStringContainsString('--arch-edge-glow-duration: 2500ms', $html);
        self::assertStringContainsString('<button type="button">Continue</button>', $html);
        self::assertStringNotContainsString('aria-hidden', $html);
        self::assertContains('<x-architect::edge-glow>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_animation_can_be_disabled_per_component_and_globally(): void
    {
        self::assertStringContainsString('data-animate="false"', Blade::render('<x-architect::edge-glow :animate="false">Content</x-architect::edge-glow>'));
        config(['architect.animations' => false]);
        self::assertStringContainsString('data-animate="false"', Blade::render('<x-architect::edge-glow>Content</x-architect::edge-glow>'));
    }

    public function test_invalid_options_are_rejected(): void
    {
        foreach ([
            '<x-architect::edge-glow color="red;display:none" />',
            '<x-architect::edge-glow :width="0" />',
            '<x-architect::edge-glow :width="9" />',
            '<x-architect::edge-glow :duration="499" />',
            '<x-architect::edge-glow :duration="10001" />',
            '<x-architect::edge-glow animate="false" />',
        ] as $template) {
            try {
                Blade::render($template);
                self::fail('Invalid edge glow option must be rejected.');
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
