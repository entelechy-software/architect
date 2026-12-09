<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

final class FlowTilesTest extends TestCase
{
    public function test_it_preserves_source_order_and_configures_responsive_columns(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::flow-tiles :columns="1" :medium="2" :large="3" gap="lg">
                <article>First</article><article>Second</article><article>Third</article>
            </x-architect::flow-tiles>
            BLADE);

        self::assertStringContainsString('--arch-tiles-columns: 1; --arch-tiles-medium: 2; --arch-tiles-large: 3;', $html);
        self::assertStringContainsString('data-gap="lg"', $html);
        self::assertLessThan(strpos($html, 'Second'), strpos($html, 'First'));
        self::assertLessThan(strpos($html, 'Third'), strpos($html, 'Second'));
        self::assertContains('<x-architect::flow-tiles>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_invalid_options_are_rejected(): void
    {
        foreach ([
            '<x-architect::flow-tiles :columns="0" />',
            '<x-architect::flow-tiles :medium="13" />',
            '<x-architect::flow-tiles gap="huge" />',
        ] as $template) {
            try {
                Blade::render($template);
                self::fail('Invalid flow tiles option must be rejected.');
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
