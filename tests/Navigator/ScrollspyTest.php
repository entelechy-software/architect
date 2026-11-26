<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Navigator;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Navigator\ArchitectNavigatorDefinition;
use Entelechy\Architect\Navigator\Items\Tab;
use Entelechy\Architect\Navigator\NavigatorBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;
use LogicException;

class ScrollspyTest extends TestCase
{
    private function toc(NavigatorBuilder $builder): ArchitectNavigatorDefinition
    {
        return $builder
            ->tab(Tab::make('Overview')->href('#overview'))
            ->tab(Tab::make('Configuration')->href('#configuration'))
            ->tab(Tab::make('API Reference')->href('#api-reference'))
            ->build();
    }

    public function test_the_documented_example_builds(): void
    {
        $definition = $this->toc(Architect::sidebar()->scrollspy(target: '#article-content', offset: 96));

        $this->assertSame(['target' => '#article-content', 'offset' => 96], $definition->scrollspy);
        $this->assertSame('sidebar', $definition->type);
        $this->assertCount(3, $definition->items);
    }

    public function test_scrollspy_is_off_by_default_and_the_offset_defaults_to_zero(): void
    {
        $this->assertNull($this->toc(Architect::sidebar())->scrollspy);
        $this->assertSame(0, $this->toc(Architect::sidebar()->scrollspy('#a'))->scrollspy['offset']);
    }

    public function test_the_builder_is_immutable(): void
    {
        $base = Architect::sidebar();
        $base->scrollspy('#a', 10);

        $this->assertNull($this->toc($base)->scrollspy);
    }

    public function test_it_needs_a_target_and_a_non_negative_offset(): void
    {
        foreach ([fn () => Architect::sidebar()->scrollspy(''), fn () => Architect::sidebar()->scrollspy('   '), fn () => Architect::sidebar()->scrollspy('#a', -1)] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_it_works_for_tabs_pills_buttons_and_sidebar(): void
    {
        foreach (['tabs', 'pills', 'buttons', 'sidebar'] as $type) {
            $definition = $this->toc(Architect::make('navigator')->type($type)->scrollspy('#a'));

            $this->assertNotNull($definition->scrollspy, $type);
        }
    }

    public function test_it_is_refused_where_there_are_no_anchors_to_follow(): void
    {
        foreach (['stepper', 'toolbar', 'dropdown'] as $type) {
            try {
                $this->toc(Architect::make('navigator')->type($type)->scrollspy('#a'));
                $this->fail("{$type} should be refused");
            } catch (LogicException $e) {
                $this->assertStringContainsString($type, $e->getMessage());
            }
        }
    }

    public function test_spa_navigators_are_refused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('SPA');

        $this->toc(Architect::sidebar()->spa()->scrollspy('#a'));
    }

    public function test_the_static_renderer_wraps_the_navigator_with_the_component_and_keeps_the_links(): void
    {
        $definition = $this->toc(Architect::sidebar()->scrollspy('#article-content', 96));

        $html = Blade::render('<x-architect::static :definition="$d" />', ['d' => $definition]);

        $this->assertStringContainsString('x-data="architectScrollspy(', $html);
        $this->assertStringContainsString("target: '#article-content'", html_entity_decode($html));
        $this->assertStringContainsString('offset: 96', $html);
        $this->assertStringContainsString('arch-scrollspy--contents', $html);
        foreach (['#overview', '#configuration', '#api-reference'] as $href) {
            $this->assertStringContainsString('href="'.$href.'"', $html);
        }
    }

    public function test_each_navigator_style_renders_inside_the_wrapper(): void
    {
        foreach (['tabs', 'pills', 'buttons', 'sidebar'] as $type) {
            $definition = $this->toc(Architect::make('navigator')->type($type)->scrollspy('#a'));

            $html = Blade::render('<x-architect::static :definition="$d" />', ['d' => $definition]);

            $this->assertStringContainsString('architectScrollspy', $html, $type);
            $this->assertStringContainsString('href="#overview"', $html, $type);
        }
    }

    public function test_without_scrollspy_nothing_is_added(): void
    {
        $html = Blade::render('<x-architect::static :definition="$d" />', ['d' => $this->toc(Architect::sidebar())]);

        $this->assertStringNotContainsString('architectScrollspy', $html);
        $this->assertStringNotContainsString('arch-scrollspy', $html);
    }

    public function test_a_hostile_target_is_escaped_not_executed(): void
    {
        $definition = $this->toc(Architect::sidebar()->scrollspy('"}); alert(1); ({"'));

        $html = Blade::render('<x-architect::static :definition="$d" />', ['d' => $definition]);

        $this->assertStringNotContainsString('alert(1); ({"', $html);
        $this->assertStringContainsString('architectScrollspy', $html);
    }

    public function test_the_standalone_component_wraps_any_links(): void
    {
        $html = Blade::render('<x-architect::scrollspy target="#article" :offset="80" class="toc"><a href="#one">One</a></x-architect::scrollspy>');

        $this->assertStringContainsString('class="arch-scrollspy toc"', $html);
        $this->assertStringContainsString("target: '#article'", html_entity_decode($html));
        $this->assertStringContainsString('offset: 80', $html);
        $this->assertStringContainsString('<a href="#one">One</a>', $html);
    }

    public function test_the_standalone_component_defaults_to_the_page_and_no_offset(): void
    {
        $html = html_entity_decode(Blade::render('<x-architect::scrollspy><a href="#one">One</a></x-architect::scrollspy>'));

        $this->assertStringContainsString('target: null', $html);
        $this->assertStringContainsString('offset: 0', $html);
    }
}
