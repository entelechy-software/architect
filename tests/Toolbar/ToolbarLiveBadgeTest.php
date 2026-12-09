<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Toolbar;

use Entelechy\Architect\Tests\TestCase;
use Entelechy\Architect\Toolbar\ArchitectToolbarDefinition;
use Entelechy\Architect\Toolbar\Contracts\ProvidesToolbarDefinition;
use Entelechy\Architect\Toolbar\Items\ToolbarBadge;
use Entelechy\Architect\Toolbar\Items\ToolbarRadioGroup;
use Entelechy\Architect\Toolbar\Items\ToolbarSearch;
use Entelechy\Architect\Toolbar\Livewire\ToolbarEngine;
use Entelechy\Architect\Toolbar\ToolbarBuilder;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use Livewire\Livewire;

final class ToolbarLiveBadgeTest extends TestCase
{
    public function test_live_badges_resolve_on_each_render_and_poll_at_the_shortest_interval(): void
    {
        LiveBadgeDefinition::$value = 42;
        $toolbar = Livewire::test(ToolbarEngine::class, ['definitionClass' => LiveBadgeDefinition::class])
            ->assertSet('hasError', false)
            ->assertSee('42')
            ->assertSee('Static badge')
            ->assertSeeHtml('wire:poll.5s');

        LiveBadgeDefinition::$value = 73;
        $toolbar->call('$refresh')->assertSee('73')->assertDontSee('42');
    }

    public function test_static_badges_do_not_poll(): void
    {
        Livewire::test(ToolbarEngine::class, ['definitionClass' => StaticBadgeDefinition::class])
            ->assertDontSee('wire:poll.', false);
    }

    public function test_invalid_callback_value_surfaces_toolbar_error(): void
    {
        LiveBadgeDefinition::$value = [];
        Livewire::test(ToolbarEngine::class, ['definitionClass' => LiveBadgeDefinition::class])
            ->assertSet('hasError', true)
            ->assertSee(__('architect::architect.toolbar_load_error'));
    }

    public function test_poll_interval_must_be_positive_and_bounded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ToolbarBadge::make('bad')->live(fn () => 1, every: 0);
    }

    public function test_bound_table_state_wins_over_late_persistence_restoration(): void
    {
        Livewire::test(ToolbarEngine::class, ['definitionClass' => BoundToolbarDefinition::class])
            ->call('loadFromLocalStorage', ['search.query' => 'stored', 'radio.status' => 'inactive'])
            ->call('requestBoundState')
            ->assertDispatched('architect:toolbar:request-state', toolbarKey: 'records-toolbar', boundTarget: 'table-class')
            ->dispatch('architect:toolbar:receive-state', toolbarKey: 'records-toolbar', state: [
                'search.query' => 'table', 'radio.status' => 'active',
            ])
            ->call('loadFromUrl', ['search.query' => 'stale', 'radio.status' => 'inactive'])
            ->call('loadFromLocalStorage', ['search.query' => 'stale'])
            ->assertSet('searchValues.query', 'table')
            ->assertSet('radioValues.status', 'active')
            ->dispatch('architect:toolbar:receive-state', toolbarKey: 'other', state: ['search.query' => 'wrong'])
            ->assertSet('searchValues.query', 'table');
    }
}

final class BoundToolbarDefinition implements ProvidesToolbarDefinition
{
    public static function definition(): ArchitectToolbarDefinition
    {
        return ToolbarBuilder::make()->key('records-toolbar')->bind('table-class')
            ->item(ToolbarSearch::make('query'))
            ->item(ToolbarRadioGroup::make('status')->option('Active', 'active')->option('Inactive', 'inactive'))
            ->build();
    }
}

final class StaticBadgeDefinition implements ProvidesToolbarDefinition
{
    public static function definition(): ArchitectToolbarDefinition
    {
        return new ArchitectToolbarDefinition(
            key: 'static-badge',
            items: [ToolbarBadge::make('static')->label('Static badge')],
            persistConfig: [],
            boundTarget: null,
            size: 'sm',
            bordered: true,
            sticky: false,
        );
    }
}

final class LiveBadgeDefinition implements ProvidesToolbarDefinition
{
    public static mixed $value = 42;

    public static function definition(): ArchitectToolbarDefinition
    {
        return new ArchitectToolbarDefinition(
            key: 'live-badge',
            items: [
                ToolbarBadge::make('count')->label('Old label')->live(fn (Container $app) => self::$value, every: 20),
                ToolbarBadge::make('fast')->live(fn () => 'Fast', every: 5),
                ToolbarBadge::make('static')->label('Static badge'),
            ],
            persistConfig: [],
            boundTarget: null,
            size: 'sm',
            bordered: true,
            sticky: false,
        );
    }
}
