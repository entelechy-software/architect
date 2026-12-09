<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class OutcomePanelTest extends TestCase
{
    public function test_variants_render_host_content_and_actions_without_a_live_region_by_default(): void
    {
        foreach (['info', 'success', 'warning', 'danger'] as $type) {
            $html = Blade::render(<<<'BLADE'
                <x-architect::outcome-panel :type="$type" :title="$title" id="result">
                    Details
                    <x-slot:action><a href="/members">View members</a></x-slot:action>
                </x-architect::outcome-panel>
            BLADE, ['type' => $type, 'title' => 'Result <unsafe>']);

            $this->assertStringContainsString('data-type="'.$type.'"', $html);
            $this->assertStringContainsString('id="result"', $html);
            $this->assertStringContainsString('Result &lt;unsafe&gt;', $html);
            $this->assertStringContainsString('aria-hidden="true"', $html);
            $this->assertStringContainsString('View members', $html);
            $this->assertStringNotContainsString('role="status"', $html);
            $this->assertStringNotContainsString('role="alert"', $html);
        }

        $this->assertContains('<x-architect::outcome-panel>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_announcements_are_opt_in_and_exclude_actions(): void
    {
        foreach (['polite' => 'status', 'assertive' => 'alert'] as $announce => $role) {
            $html = Blade::render(<<<'BLADE'
                <x-architect::outcome-panel :announce="$announce" title="Saved">
                    Completed.
                    <x-slot:action><button type="button">Continue</button></x-slot:action>
                </x-architect::outcome-panel>
            BLADE, ['announce' => $announce]);

            $document = new \DOMDocument;
            $previous = libxml_use_internal_errors(true);
            try {
                $document->loadHTML($html);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $xpath = new \DOMXPath($document);
            $this->assertSame(1, $xpath->query("//*[@role='{$role}' and contains(., 'Completed.')]")->length);
            $this->assertSame(0, $xpath->query("//*[@role='{$role}']//button")->length);
        }
    }

    public function test_invalid_options_fail_explicitly(): void
    {
        foreach (['<x-architect::outcome-panel type="unknown" />', '<x-architect::outcome-panel announce="unknown" />'] as $template) {
            try {
                Blade::render($template);
                $this->fail('Invalid outcome option should fail.');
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
