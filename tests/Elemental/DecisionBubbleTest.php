<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class DecisionBubbleTest extends TestCase
{
    public function test_confirm_is_host_owned_and_pending_and_error_states_are_exposed(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::decision-bubble name="archive" label="Archive" title="Confirm archive"
                message="Archive this record?" confirm-label="Archive" action="archive"
                :pending="true" error="Please try again." />
        BLADE);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('aria-labelledby="arch-decision-archive-title"', $html);
        $this->assertStringContainsString('wire:click="archive"', $html);
        $this->assertStringContainsString('wire:loading.attr="disabled"', $html);
        $this->assertStringContainsString('architect:decision:confirm', $html);
        $this->assertStringContainsString('role="alert">Please try again.', $html);
        $this->assertStringContainsString('data-pending="true"', $html);
        $this->assertSame(3, substr_count($html, ' disabled'));
        $this->assertContains('<x-architect::decision-bubble>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_invalid_names_labels_and_method_names_fail(): void
    {
        foreach ([
            '<x-architect::decision-bubble name="bad name" label="Go" title="Confirm" message="Proceed?" confirm-label="Go" />',
            '<x-architect::decision-bubble name="ok" label="" title="Confirm" message="Proceed?" confirm-label="Go" />',
            '<x-architect::decision-bubble name="ok" label="Go" title="Confirm" message="Proceed?" confirm-label="Go" action="run(1)" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail('Invalid decision configuration should fail.');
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
