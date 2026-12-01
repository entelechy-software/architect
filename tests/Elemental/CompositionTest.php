<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Mcp\Support\DocsLibrary;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

class CompositionTest extends TestCase
{
    public function test_components_compose_with_existing_architect_components(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::page-frame gap="lg" id="workspace">
                <x-slot:header>Heading</x-slot:header>
                <x-slot:aside><x-architect::badge>Side</x-architect::badge></x-slot:aside>
                <x-architect::gap-group direction="vertical">
                    <x-architect::cell-matrix :columns="1" :medium="2" :large="3">
                        <x-architect::card>First card</x-architect::card>
                        <x-architect::card>Second card</x-architect::card>
                    </x-architect::cell-matrix>
                    <x-architect::rule-line />
                    <x-architect::flow-row align="center" justify="between" :wrap="false">
                        <x-architect::button>Open</x-architect::button>
                        <x-architect::rule-line :vertical="true" />
                    </x-architect::flow-row>
                </x-architect::gap-group>
                <x-slot:footer>Footer</x-slot:footer>
            </x-architect::page-frame>
        BLADE);

        foreach (['arch-page-frame', 'id="workspace"', '<header', '<aside', '<footer', 'arch-badge', 'arch-card', 'arch-button', 'data-wrap="false"', 'aria-orientation="vertical"', '--arch-matrix-columns: 1', '--arch-matrix-medium: 2', '--arch-matrix-large: 3'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
    }

    public function test_invalid_layout_configuration_fails_explicitly(): void
    {
        foreach ([
            '<x-architect::cell-matrix :columns="0" />',
            '<x-architect::cell-matrix :medium="13" />',
            '<x-architect::cell-matrix columns="1; color:red" />',
            '<x-architect::flow-row align="invalid" />',
            '<x-architect::gap-group direction="diagonal" />',
            '<x-architect::page-frame gap="huge" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail("Expected invalid configuration to fail: {$template}");
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause instanceof ViewException && $cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                $this->assertInstanceOf(\InvalidArgumentException::class, $cause);
            }
        }
    }

    public function test_mcp_catalogue_and_packaged_docs_include_all_components(): void
    {
        $tags = array_column((new ComponentCatalogue)->blade(), 'tag');
        $docs = (new DocsLibrary)->page('architect-styling');
        $this->assertNotNull($docs);
        foreach (['rule-line', 'flow-row', 'gap-group', 'cell-matrix', 'page-frame'] as $name) {
            $this->assertContains("<x-architect::{$name}>", $tags);
            $this->assertStringContainsString($name, file_get_contents(__DIR__.'/../../resources/mcp/docs/architect-styling.html'));
        }
    }
}
