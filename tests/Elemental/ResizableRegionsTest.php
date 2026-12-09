<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

final class ResizableRegionsTest extends TestCase
{
    public function test_it_renders_panes_and_accessible_dividers_in_source_order(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::resizable-regions name="sample" label="Example" orientation="vertical" :panes="[
                ['key' => 'first', 'label' => 'First', 'size' => 30, 'collapsible' => true],
                ['key' => 'second', 'label' => 'Second', 'size' => 70],
            ]">
                <x-slot:first><p>First content</p></x-slot:first>
                <x-slot:second><p>Second content</p></x-slot:second>
            </x-architect::resizable-regions>
            BLADE);
        self::assertStringContainsString('aria-orientation="horizontal"', $html);
        self::assertStringContainsString('aria-controls="arch-region-sample-first"', $html);
        self::assertStringContainsString('role="status"', $html);
        self::assertLessThan(strpos($html, 'Second content'), strpos($html, 'First content'));
        self::assertContains('<x-architect::resizable-regions>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_invalid_configurations_are_rejected(): void
    {
        foreach ([
            "['key' => 'first', 'label' => 'First', 'size' => 20]",
            "['key' => 'first', 'label' => 'First', 'size' => 50, 'min' => 51]",
            "['key' => 'missing', 'label' => 'First', 'size' => 50]",
            "['key' => 'second', 'label' => 'First', 'size' => 50]",
        ] as $invalid) {
            $template = '<x-architect::resizable-regions name="sample" label="Example" :panes="['.$invalid.", ['key' => 'second', 'label' => 'Second', 'size' => 50]]\">"
                .'<x-slot:first>One</x-slot:first><x-slot:second>Two</x-slot:second></x-architect::resizable-regions>';
            try {
                Blade::render($template);
                self::fail('Invalid pane configuration must fail.');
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
