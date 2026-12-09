<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class HintBubbleTest extends TestCase
{
    public function test_hint_is_named_and_describes_its_trigger_without_interactive_content(): void
    {
        $html = Blade::render('<x-architect::hint-bubble name="sample" label="Details" :description="$description" placement="bottom" />', ['description' => 'Use <care>']);
        $this->assertStringContainsString('aria-describedby="arch-hint-sample"', $html);
        $this->assertStringContainsString('id="arch-hint-sample"', $html);
        $this->assertStringContainsString('role="tooltip"', $html);
        $this->assertStringContainsString('tooltip: true', $html);
        $this->assertStringContainsString('Use &lt;care&gt;', $html);
        $this->assertContains('<x-architect::hint-bubble>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_invalid_name_label_description_and_placement_fail(): void
    {
        foreach ([
            '<x-architect::hint-bubble name="bad name" label="Info" description="Help" />',
            '<x-architect::hint-bubble name="test" label="" description="Help" />',
            '<x-architect::hint-bubble name="test" label="Info" description="" />',
            '<x-architect::hint-bubble name="test" label="Info" description="Help" placement="middle" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail('Invalid hint configuration should fail.');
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
