<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Interactive\Calendar\CalendarBuilder;
use Entelechy\Architect\Interactive\Kanban\KanbanBuilder;
use Entelechy\Architect\Interactive\Sortable\SortableBuilder;
use Entelechy\Architect\Panels\ArchitectDashboardDefinition;
use Entelechy\Architect\Panels\Contracts\ProvidesDashboardDefinition;
use Entelechy\Architect\Panels\DashboardBuilder;
use Entelechy\Architect\Panels\Livewire\PanelEngine;
use Entelechy\Architect\Permissions\AllowAllPermissionResolver;
use Entelechy\Architect\Stats\ArchitectStatDefinition;
use Entelechy\Architect\Stats\Contracts\ProvidesStatDefinition;
use Entelechy\Architect\Stats\Livewire\DashboardEngine;
use Entelechy\Architect\Stats\StatBuilder;
use Entelechy\Architect\Support\LiveRefresh;
use Entelechy\Architect\Table\AbstractEloquentDataModel;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\Fixtures\Interactive\InteractiveItem;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;
use Livewire\Livewire;
use LogicException;

class LiveRefreshTest extends TestCase
{
    public function test_it_defaults_to_pausing_when_hidden_with_an_indicator(): void
    {
        $live = LiveRefresh::make(15);

        $this->assertSame(['seconds' => 15, 'pauseWhenHidden' => true, 'indicator' => true, 'fingerprintOn' => null], $live->toArray());
    }

    public function test_the_interval_has_a_floor_from_config_and_a_ceiling(): void
    {
        foreach ([0, 4, -1, 86401] as $seconds) {
            try {
                LiveRefresh::make($seconds);
                $this->fail("Expected {$seconds} to be refused.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(5, LiveRefresh::make(5)->seconds);

        config()->set('architect.live_refresh.min_seconds', 30);
        $this->expectException(InvalidArgumentException::class);
        LiveRefresh::make(20);
    }

    public function test_a_fingerprint_must_not_be_blank_and_is_trimmed(): void
    {
        $this->assertSame('updated_at', LiveRefresh::make(10, fingerprintOn: ' updated_at ')->fingerprintOn);

        $this->expectException(InvalidArgumentException::class);
        LiveRefresh::make(10, fingerprintOn: '  ');
    }

    public function test_it_round_trips_through_an_array(): void
    {
        $live = LiveRefresh::make(60, pauseWhenHidden: false, indicator: false, fingerprintOn: 'id');

        $this->assertSame($live->toArray(), LiveRefresh::fromArray($live->toArray())->toArray());
    }

    public function test_the_status_component_renders_an_indicator_with_a_pause_button(): void
    {
        $html = Blade::render('<x-architect::live-refresh-status :seconds="20" name="orders" />');

        $this->assertStringContainsString('architectLiveRefresh(', $html);
        $this->assertStringContainsString('seconds: 20', $html);
        $this->assertStringContainsString('name: "orders"', str_replace(['&quot;', "'"], ['"', '"'], $html));
        $this->assertStringContainsString('arch-live-refresh__label', $html);
        $this->assertStringContainsString('aria-pressed', $html);
        $this->assertStringContainsString('Pause live updates', $html);
        $this->assertStringNotContainsString(' hidden', $html);
    }

    public function test_without_an_indicator_only_the_hidden_timer_is_rendered(): void
    {
        $html = Blade::render('<x-architect::live-refresh-status :seconds="20" :indicator="false" />');

        $this->assertStringContainsString('architectLiveRefresh(', $html);
        $this->assertMatchesRegularExpression('/\shidden\s/', $html);
        $this->assertStringNotContainsString('arch-live-refresh__label', $html);
        $this->assertStringNotContainsString('aria-pressed', $html);
    }

    public function test_the_component_refuses_a_too_short_interval(): void
    {
        $this->expectException(\Throwable::class);
        Blade::render('<x-architect::live-refresh-status :seconds="2" />');
    }

    public function test_the_wrapper_renders_the_indicator_above_its_content(): void
    {
        $html = Blade::render('<x-architect::live-refresh :seconds="15" method="loadStats" :args="[3]" class="stats">CONTENT</x-architect::live-refresh>');

        $this->assertLessThan(strpos($html, 'CONTENT'), strpos($html, 'arch-live-refresh__label'));
        $this->assertStringContainsString('class="stats"', $html);
        $this->assertStringContainsString('loadStats', $html);
    }

    public function test_every_message_is_translatable_text_not_markup(): void
    {
        $html = Blade::render('<x-architect::live-refresh-status :seconds="20" />');

        foreach (['Updated just now', 'Update failed, retrying in :count s', 'Resume live updates'] as $text) {
            $this->assertStringContainsString(str_replace("'", '&#039;', $text), str_replace(['&quot;'], ['"'], $html));
        }
    }

    // ── builders ─────────────────────────────────────────────────────────

    private function table(): TableBuilder
    {
        return TableBuilder::make()
            ->model(LiveWidgetDataModel::class)
            ->permissions(read: 'w.read', create: 'w.create', modify: 'w.modify', remove: 'w.remove');
    }

    public function test_a_table_can_be_given_live_refresh(): void
    {
        $definition = $this->table()->liveRefresh(seconds: 15, pauseWhenHidden: false, fingerprintOn: 'updated_at')->build();

        $this->assertSame(15, $definition->liveRefresh->seconds);
        $this->assertFalse($definition->liveRefresh->pauseWhenHidden);
        $this->assertSame('updated_at', $definition->liveRefresh->fingerprintOn);
        $this->assertNull($this->table()->build()->liveRefresh);
    }

    public function test_the_table_builder_stays_immutable(): void
    {
        $base = $this->table();
        $base->liveRefresh(10);

        $this->assertNull($base->build()->liveRefresh);
    }

    public function test_a_table_cannot_have_both_live_refresh_and_auto_refresh(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('replaces autoRefresh');
        $this->table()->autoRefresh(10)->liveRefresh(10)->build();
    }

    public function test_a_table_with_live_refresh_renders_the_indicator_and_one_without_does_not(): void
    {
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        config()->set('architect.permissions.resolver', AllowAllPermissionResolver::class);

        $with = Livewire::test(Engine::class, ['definitionClass' => LiveTableDefinition::class])->html();
        $without = Livewire::test(Engine::class, ['definitionClass' => PlainLiveTableDefinition::class])->html();

        $this->assertStringContainsString('architectLiveRefresh(', $with);
        $this->assertStringContainsString('checkAutoRefreshFingerprint', $with);
        $this->assertStringContainsString('arch-live-refresh__label', $with);
        $this->assertStringNotContainsString('architectLiveRefresh(', $without);
    }

    public function test_a_dashboard_can_be_given_live_refresh_and_not_together_with_poll(): void
    {
        $definition = StatBuilder::make()->type('dashboard')->liveRefresh(20)->build();

        $this->assertSame(20, $definition->liveRefresh->seconds);
        $this->assertNull(StatBuilder::make()->type('dashboard')->build()->liveRefresh);

        $this->expectException(LogicException::class);
        StatBuilder::make()->type('dashboard')->poll(10)->liveRefresh(10)->build();
    }

    public function test_a_stats_dashboard_renders_the_indicator(): void
    {
        $engine = Livewire::test(DashboardEngine::class, ['definitionClass' => LiveStatsDashboard::class])->html();

        $this->assertStringContainsString('architectLiveRefresh(', $engine);
        $this->assertStringContainsString('arch-live-refresh__label', $engine);
    }

    public function test_a_panel_dashboard_can_be_given_live_refresh(): void
    {
        $this->assertNull(DashboardBuilder::make('x')->build()->liveRefresh);
        $this->assertSame(30, DashboardBuilder::make('x')->liveRefresh()->build()->liveRefresh->seconds);

        $html = Livewire::test(PanelEngine::class, ['definitionClass' => LivePanelDashboard::class])->html();

        $this->assertStringContainsString('architectLiveRefresh(', $html);
    }

    public function test_the_interactive_builders_carry_live_refresh_through_their_payload(): void
    {
        $sortable = SortableBuilder::fromPayload(Architect::sortable(InteractiveItem::class)->liveRefresh(10, pauseWhenHidden: false)->toPayload());
        $kanban = KanbanBuilder::fromPayload(Architect::kanban(InteractiveItem::class)->groupBy('stage')->column('a', 'A')->liveRefresh(20, indicator: false)->toPayload());
        $calendar = CalendarBuilder::fromPayload(Architect::calendar(InteractiveItem::class)->dateColumn('created_at')->liveRefresh(30)->toPayload());

        $this->assertSame(10, $sortable->getLiveRefresh()->seconds);
        $this->assertFalse($sortable->getLiveRefresh()->pauseWhenHidden);
        $this->assertSame(20, $kanban->getLiveRefresh()->seconds);
        $this->assertFalse($kanban->getLiveRefresh()->indicator);
        $this->assertSame(30, $calendar->getLiveRefresh()->seconds);

        $this->assertNull(SortableBuilder::fromPayload(Architect::sortable(InteractiveItem::class)->toPayload())->getLiveRefresh());
        $this->assertNull(Architect::calendar(InteractiveItem::class)->liveRefresh(30)->liveRefresh(null)->getLiveRefresh());
    }

    public function test_the_interactive_builders_refuse_a_too_short_interval(): void
    {
        foreach ([
            fn () => Architect::sortable(InteractiveItem::class)->liveRefresh(1),
            fn () => Architect::kanban(InteractiveItem::class)->liveRefresh(1),
            fn () => Architect::calendar(InteractiveItem::class)->liveRefresh(1),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}

final class LiveWidgetModel extends Model
{
    protected $table = 'live_widgets';

    protected $guarded = [];
}

final class LiveWidgetDataModel extends AbstractEloquentDataModel
{
    public function modelClass(): string
    {
        return LiveWidgetModel::class;
    }
}

final class LiveTableDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Widgets')
            ->model(LiveWidgetDataModel::class)
            ->permissions(read: 'w.read', create: 'w.create', modify: 'w.modify', remove: 'w.remove')
            ->column(Column::make('name')->label('Name')->type('text'))
            ->liveRefresh(seconds: 15, fingerprintOn: 'updated_at')
            ->build();
    }
}

final class PlainLiveTableDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Widgets')
            ->model(LiveWidgetDataModel::class)
            ->permissions(read: 'w.read', create: 'w.create', modify: 'w.modify', remove: 'w.remove')
            ->column(Column::make('name')->label('Name')->type('text'))
            ->build();
    }
}

final class LiveStatsDashboard implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        return StatBuilder::make()->type('dashboard')->title('Live')->liveRefresh(20)->build();
    }
}

final class LivePanelDashboard implements ProvidesDashboardDefinition
{
    public static function definition(): ArchitectDashboardDefinition
    {
        return DashboardBuilder::make('live')->liveRefresh(20)->build();
    }
}
