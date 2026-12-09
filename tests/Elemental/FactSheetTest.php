<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use DOMDocument;
use DOMXPath;
use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class FactSheetTest extends TestCase
{
    public function test_it_renders_ordered_semantic_label_value_pairs_and_spans(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::fact-sheet :columns="1" :medium="2" :large="3" variant="bordered" id="details">
                <x-architect::fact-sheet-item :label="$label">Active</x-architect::fact-sheet-item>
                <x-architect::fact-sheet-item label="Notes" :span="2"><a href="/members">View members</a></x-architect::fact-sheet-item>
            </x-architect::fact-sheet>
        BLADE, ['label' => 'Status <safe>']);

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query("//dl[@id='details' and @data-variant='bordered']/div[1]/dt[text()='Status <safe>']")->length);
        $this->assertSame(1, $xpath->query("//dl[@id='details']/div[1]/dd[text()='Active']")->length);
        $this->assertSame(1, $xpath->query("//dl[@id='details']/div[2]/dt[text()='Notes']")->length);
        $this->assertSame(1, $xpath->query("//dl[@id='details']/div[2]/dd/a[@href='/members']")->length);
        $this->assertStringContainsString('--arch-matrix-medium: 2', $html);
        $this->assertStringContainsString('--arch-matrix-large: 3', $html);
        $this->assertStringContainsString('--arch-fact-span: 2', $html);
        $this->assertStringContainsString('Status &lt;safe&gt;', $html);
        $tags = array_column((new ComponentCatalogue)->blade(), 'tag');
        $this->assertContains('<x-architect::fact-sheet>', $tags);
        $this->assertContains('<x-architect::fact-sheet-item>', $tags);
    }

    public function test_invalid_configuration_fails_explicitly(): void
    {
        foreach ([
            '<x-architect::fact-sheet :columns="0" />',
            '<x-architect::fact-sheet variant="unknown" />',
            '<x-architect::fact-sheet-item label="" />',
            '<x-architect::fact-sheet-item label="Status" :span="13" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail('Invalid fact sheet option should fail.');
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause instanceof ViewException && $cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                $this->assertInstanceOf(InvalidArgumentException::class, $cause);
            }
        }
    }
}
