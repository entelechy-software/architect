<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Navigator;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Navigator\ArchitectNavigatorDefinition;
use Entelechy\Architect\Navigator\Contracts\ProvidesNavigatorDefinition;
use Entelechy\Architect\Navigator\Items\PinnedTab;
use Entelechy\Architect\Navigator\Items\Tab;
use Entelechy\Architect\Navigator\NavigatorBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

final class NavigatorLayoutTest extends TestCase
{
    public function test_standalone_layout_renders_the_navigator_and_content(): void
    {
        $nav = NavigatorBuilder::make()->type('sidebar')->position('right')
            ->tab(Tab::make('Example link')->href('/example'))->build();

        $html = Blade::render('<x-architect::navigator-layout :definition="$nav"><p>Page content</p></x-architect::navigator-layout>', ['nav' => $nav]);

        self::assertStringContainsString('data-position="right"', $html);
        self::assertStringContainsString('Example link', $html);
        self::assertLessThan(strpos($html, 'Example link'), strpos($html, 'Page content'));
    }

    public function test_no_definition_leaves_content_unwrapped(): void
    {
        $html = Blade::render('<x-architect::navigator-layout><p>Page content</p></x-architect::navigator-layout>');

        self::assertStringContainsString('<p>Page content</p>', $html);
        self::assertStringNotContainsString('arch-navigator-layout', $html);
    }

    public function test_dropdown_uses_the_active_item_label_for_its_trigger(): void
    {
        $nav = NavigatorBuilder::make()->type('dropdown')
            ->tab(Tab::make('Overview')->icon('fas fa-house')->href('/'))
            ->build();

        $html = Blade::render('<x-architect::static :definition="$nav" :wrap-in-card="false" />', ['nav' => $nav]);

        self::assertStringContainsString('Overview', $html);
        self::assertStringContainsString('aria-haspopup="menu"', $html);
        self::assertStringContainsString('fa-chevron-down', $html);
        self::assertStringNotContainsString('Navigate', $html);
    }

    public function test_tabbed_workspace_renders_a_workspace_definition_and_tab_semantics(): void
    {
        $html = Blade::render(
            '<x-architect::tabbed-workspace :definition-class="$definition" />',
            ['definition' => TabbedWorkspaceTestDefinition::class],
        );

        self::assertStringContainsString('arch-module-tabs', $html);
        self::assertStringContainsString('role="tablist"', $html);
        self::assertStringContainsString('role="tab"', $html);
        self::assertStringContainsString('role="tabpanel"', $html);
        self::assertStringContainsString('wire:key="workspace-tab-pinned-inbox"', $html);
        self::assertStringContainsString('wire:key="workspace-tab-panel-pinned-inbox"', $html);
        self::assertMatchesRegularExpression(
            '/<div(?=[^>]*class="arch-module-tabs")(?=[^>]*wire:snapshot=)[^>]*>/s',
            $html,
        );
        self::assertStringContainsString('Inbox', $html);
        self::assertContains(
            '<x-architect::tabbed-workspace>',
            array_column((new ComponentCatalogue)->blade(), 'tag'),
        );
    }

    public function test_tabbed_workspace_rejects_non_workspace_navigators(): void
    {
        try {
            Blade::render(
                '<x-architect::tabbed-workspace :definition-class="$definition" />',
                ['definition' => TabbedWorkspaceInvalidTestDefinition::class],
            );
            self::fail('A non-workspace navigator should not render as a tabbed workspace.');
        } catch (ViewException $exception) {
            $cause = $exception;
            while ($cause instanceof ViewException && $cause->getPrevious() !== null) {
                $cause = $cause->getPrevious();
            }
            self::assertInstanceOf(InvalidArgumentException::class, $cause);
        }
    }
}

final class TabbedWorkspaceTestDefinition implements ProvidesNavigatorDefinition
{
    public static function definition(): ArchitectNavigatorDefinition
    {
        return NavigatorBuilder::make()
            ->type('workspace-tabs')
            ->workspaceKey('test-workspace')
            ->pinnedTab(PinnedTab::make('Inbox')->noContent())
            ->build();
    }
}

final class TabbedWorkspaceInvalidTestDefinition implements ProvidesNavigatorDefinition
{
    public static function definition(): ArchitectNavigatorDefinition
    {
        return NavigatorBuilder::make()
            ->type('dropdown')
            ->tab(Tab::make('Overview')->href('/'))
            ->build();
    }
}
