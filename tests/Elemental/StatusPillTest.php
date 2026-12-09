<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class StatusPillTest extends TestCase
{
    public function test_static_and_interactive_pills_render_named_controls(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::status-pill label="Active" color="success" />
            <x-architect::status-pill label="Needs & review" :selectable="true" :selected="true" :dismissible="true" :disabled="true" />
        BLADE);
        $this->assertStringContainsString('data-color="success"', $html);
        $this->assertStringContainsString('aria-pressed="true"', $html);
        $this->assertStringContainsString('aria-label="Remove Needs &amp; review"', $html);
        $this->assertStringContainsString('architect:status-pill-select', $html);
        $this->assertStringContainsString('architect:status-pill-dismiss', $html);
        $this->assertSame(2, substr_count($html, 'disabled'));
        $this->assertContains('<x-architect::status-pill>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_dismiss_label_uses_the_package_translation(): void
    {
        app('translator')->addLines(['architect.status_pill_remove' => 'Discard :label'], 'test', 'architect');
        app()->setLocale('test');
        $html = Blade::render('<x-architect::status-pill label="Draft" :dismissible="true" />');
        $this->assertStringContainsString('aria-label="Discard Draft"', $html);
    }

    public function test_invalid_inputs_fail_explicitly(): void
    {
        foreach ([
            '<x-architect::status-pill label="" />',
            '<x-architect::status-pill label="Ready" color="unknown" />',
            '<x-architect::status-pill label="Ready" variant="unknown" />',
            '<x-architect::status-pill label="Ready" size="unknown" />',
            '<x-architect::status-pill label="Ready" :selected="true" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail('Invalid status pill configuration should fail.');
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
