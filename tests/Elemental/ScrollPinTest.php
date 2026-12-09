<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

final class ScrollPinTest extends TestCase
{
    public function test_it_wraps_content_and_configures_a_logical_edge(): void
    {
        $html = Blade::render('<x-architect::scroll-pin edge="start" :offset="12" id="pin"><button type="button">Action</button></x-architect::scroll-pin>');

        self::assertStringContainsString('id="pin"', $html);
        self::assertStringContainsString('data-edge="start"', $html);
        self::assertStringContainsString('data-enabled="true"', $html);
        self::assertStringContainsString('--arch-scroll-pin-offset: 12px', $html);
        self::assertStringContainsString('<button type="button">Action</button>', $html);
        self::assertContains('<x-architect::scroll-pin>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_it_can_be_disabled_and_rejects_invalid_options(): void
    {
        self::assertStringContainsString('data-enabled="false"', Blade::render('<x-architect::scroll-pin :enabled="false">Content</x-architect::scroll-pin>'));

        foreach ([
            '<x-architect::scroll-pin edge="left" />',
            '<x-architect::scroll-pin :offset="-1" />',
            '<x-architect::scroll-pin :offset="1025" />',
            '<x-architect::scroll-pin enabled="false" />',
        ] as $template) {
            try {
                Blade::render($template);
                self::fail('Invalid scroll pin option must be rejected.');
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
