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

class RevealGroupTest extends TestCase
{
    public function test_independent_and_exclusive_groups_render_disclosures_and_disabled_items(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::reveal-group id="independent">
                <x-architect::reveal-item title="First" :open="true"><a href="/members">Members</a></x-architect::reveal-item>
                <x-architect::reveal-item title="Disabled" :disabled="true">Unavailable</x-architect::reveal-item>
            </x-architect::reveal-group>
            <x-architect::reveal-group :exclusive="true" name="details-group" id="exclusive">
                <x-architect::reveal-item title="Second">
                    Second content
                    <x-architect::reveal-group id="nested-independent">
                        <x-architect::reveal-item title="Nested one">Nested content</x-architect::reveal-item>
                        <x-architect::reveal-item title="Nested two">Nested content</x-architect::reveal-item>
                    </x-architect::reveal-group>
                </x-architect::reveal-item>
                <x-architect::reveal-item title="Third">Third content</x-architect::reveal-item>
            </x-architect::reveal-group>
        BLADE);
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query("//*[@id='independent']/details[@open and not(@name)]/summary[text()='First']")->length);
        $this->assertSame(1, $xpath->query("//*[@id='independent']/details/div/a[@href='/members']")->length);
        $this->assertSame(1, $xpath->query("//*[@id='independent']/div/button[@disabled and text()='Disabled']")->length);
        $this->assertStringNotContainsString('Unavailable', $html);
        $this->assertSame(2, $xpath->query("//*[@id='exclusive']/details[@name='details-group']/summary")->length);
        $this->assertSame(2, $xpath->query("//*[@id='nested-independent']/details[not(@name)]")->length);
        $tags = array_column((new ComponentCatalogue)->blade(), 'tag');
        $this->assertContains('<x-architect::reveal-group>', $tags);
        $this->assertContains('<x-architect::reveal-item>', $tags);
    }

    public function test_invalid_group_and_item_configuration_fails_explicitly(): void
    {
        foreach ([
            '<x-architect::reveal-group :exclusive="true" />',
            '<x-architect::reveal-item title="" />',
            '<x-architect::reveal-item title="Disabled" :open="true" :disabled="true" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail('Invalid reveal configuration should fail.');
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
