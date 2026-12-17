<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class QuickDockTest extends TestCase
{
    public function test_dock_renders_named_groups_and_a_native_return_link(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::quick-dock label="Workspace actions" placement="start" start-target="workspace" start-label="Return to workspace">
                <x-architect::quick-dock-group label="Editing">
                    <button type="button">Edit</button><a href="/members">Members</a>
                </x-architect::quick-dock-group>
            </x-architect::quick-dock>
        BLADE);
        $this->assertStringContainsString('data-placement="start" aria-label="Workspace actions" x-data="architectQuickDock"', $html);
        $this->assertStringContainsString('role="group" aria-label="Editing"', $html);
        $this->assertStringContainsString('href="#workspace"', $html);
        $this->assertStringContainsString('Return to workspace', $html);
        $this->assertContains('<x-architect::quick-dock>', array_column((new ComponentCatalogue)->blade(), 'tag'));
        $this->assertContains('<x-architect::quick-dock-group>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_invalid_labels_placement_and_target_fail_explicitly(): void
    {
        foreach ([
            '<x-architect::quick-dock label="" />',
            '<x-architect::quick-dock label="Actions" placement="left" />',
            '<x-architect::quick-dock label="Actions" start-target="bad id" start-label="Top" />',
            '<x-architect::quick-dock label="Actions" start-target="top" />',
            '<x-architect::quick-dock-group label="" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail('Invalid quick dock configuration should fail.');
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
