<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class ToggleGroupTest extends TestCase
{
    private const ITEMS = "[['value' => 'bold', 'label' => 'Bold'], ['value' => 'italic', 'label' => 'Italic', 'icon' => 'fas fa-italic'], ['value' => 'underline', 'label' => 'Underline', 'disabled' => true]]";

    public function test_it_renders_a_named_group_of_native_pressed_buttons(): void
    {
        $html = Blade::render('<x-architect::toggle-group label="Formatting" name="format" type="multiple" :value="[\'bold\']" :items="'.self::ITEMS.'" />');

        $this->assertStringContainsString('role="group" aria-label="Formatting"', $html);
        $this->assertSame(3, substr_count($html, 'data-toggle-item'));
        $this->assertStringContainsString("x-bind:aria-pressed=\"pressed('bold')", $html);
        $this->assertStringContainsString('fas fa-italic', $html);
        $this->assertMatchesRegularExpression('/data-toggle-item\s+disabled[^>]*>\s*<span>Underline/', $html);
        $this->assertStringContainsString('wire:ignore', $html);
        $this->assertStringContainsString('x-on:keydown="key($event)"', $html);
    }

    public function test_a_required_single_group_starts_with_its_first_enabled_item_pressed(): void
    {
        $html = Blade::render('<x-architect::toggle-group label="Align" name="align" :required="true" :items="[[\'value\' => \'left\', \'label\' => \'Left\', \'disabled\' => true], [\'value\' => \'center\', \'label\' => \'Center\']]" />');

        $this->assertStringContainsString('\u0022value\u0022:\u0022center\u0022', $html);
    }

    public function test_invalid_options_fail_explicitly(): void
    {
        foreach ([
            '<x-architect::toggle-group label="" name="a" :items="'.self::ITEMS.'" />',
            '<x-architect::toggle-group label="L" name="a b" :items="'.self::ITEMS.'" />',
            '<x-architect::toggle-group label="L" name="a" :items="[]" />',
            '<x-architect::toggle-group label="L" name="a" type="many" :items="'.self::ITEMS.'" />',
            '<x-architect::toggle-group label="L" name="a" value="nope" :items="'.self::ITEMS.'" />',
            '<x-architect::toggle-group label="L" name="a" type="multiple" :value="[\'nope\']" :items="'.self::ITEMS.'" />',
            '<x-architect::toggle-group label="L" name="a" :items="[[\'value\' => \'x\', \'label\' => \'X\'], [\'value\' => \'x\', \'label\' => \'Y\']]" />',
            '<x-architect::toggle-group label="L" name="a" :items="[[\'value\' => \'x\', \'label\' => \'X\', \'icon\' => \'a&quot; onclick=&quot;b\']]" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail("Expected failure: {$template}");
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                $this->assertInstanceOf(InvalidArgumentException::class, $cause, $template);
            }
        }
    }
}
