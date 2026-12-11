<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Navigator;

use Entelechy\Architect\Navigator\Items\Tab;
use Entelechy\Architect\Navigator\NavigatorBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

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
}
