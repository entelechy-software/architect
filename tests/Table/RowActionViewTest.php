<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Table\AbstractEloquentDataModel;
use Entelechy\Architect\Table\Actions\HeaderAction;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ArchitectDataModel;
use Entelechy\Architect\Table\Contracts\ArchitectRowAction;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\Livewire\FormPanel;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

class RowActionViewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

        Schema::create('view_widgets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('internal_ref')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('view_widgets');

        parent::tearDown();
    }

    public function test_engine_dispatches_open_view_for_the_view_row_action(): void
    {
        $widget = ViewWidgetModel::query()->create(['name' => 'Ada', 'internal_ref' => 'REF-1']);

        Livewire::test(Engine::class, ['definitionClass' => ViewWidgetTableDefinition::class])
            ->call('handleRowAction', 'view', $widget->getKey())
            ->assertDispatched('architect:open-view', definitionClass: ViewWidgetTableDefinition::class, id: $widget->getKey());
    }

    public function test_view_panel_falls_back_to_a_generic_label_value_list_built_from_columns(): void
    {
        $widget = ViewWidgetModel::query()->create(['name' => 'Ada', 'internal_ref' => 'REF-1']);

        Livewire::test(FormPanel::class, ['definitionClass' => ViewWidgetTableDefinition::class])
            ->call('openView', ViewWidgetTableDefinition::class, $widget->getKey())
            ->assertSet('panelState', 'view')
            ->assertSet('viewRecord', [
                ['label' => 'ID', 'value' => $widget->getKey()],
                ['label' => 'Name', 'value' => 'Ada'],
            ]);
    }

    public function test_global_animation_setting_controls_decorative_header_action_animations(): void
    {
        config(['architect.animations' => true]);
        $animated = Livewire::test(Engine::class, ['definitionClass' => ActionAnimationTableDefinition::class])->html();
        $this->assertStringContainsString('arch-btn--anim-pulse', $animated);

        config(['architect.animations' => false]);
        $static = Livewire::test(Engine::class, ['definitionClass' => ActionAnimationTableDefinition::class])->html();
        $this->assertStringNotContainsString('arch-btn--anim-pulse', $static);
        $this->assertStringContainsString('wire:loading.class="arch-btn--loading"', $static);
        $this->assertStringContainsString('aria-label="Pulse"', $static);
        $this->assertStringContainsString('aria-label="Refresh"', $static);
    }

    public function test_custom_actions_target_the_requested_row_not_the_first_list_row(): void
    {
        $first = ViewWidgetModel::query()->create(['name' => 'First', 'internal_ref' => 'REF-1']);
        $target = ViewWidgetModel::query()->create(['name' => 'Target', 'internal_ref' => 'REF-2']);

        $custom = Livewire::test(Engine::class, ['definitionClass' => ActionAccessibilityTableDefinition::class]);
        $custom->call('handleCustomRowAction', 'approve-row', $target->getKey())
            ->assertSet('rowActionMessage', 'Approved.');

        self::assertSame('REF-1', $first->fresh()->internal_ref);
        self::assertSame('approved', $target->fresh()->internal_ref);
    }
}

final class ViewWidgetModel extends Model
{
    protected $table = 'view_widgets';

    protected $guarded = [];
}

final class ViewWidgetDataModel extends AbstractEloquentDataModel
{
    public function modelClass(): string
    {
        return ViewWidgetModel::class;
    }
}

final class ViewWidgetTableDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('View Widgets')
            ->model(ViewWidgetDataModel::class)
            ->permissions(
                read: 'view-widgets.read',
                create: 'view-widgets.create',
                modify: 'view-widgets.modify',
                remove: 'view-widgets.remove',
            )
            ->column(Column::make('name')->label('Name')->type('text')->sortable())
            ->column(Column::make('internal_ref')->label('Internal Ref')->hideOnIndex())
            ->viewable()
            ->build();
    }
}

final class ActionAnimationTableDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Action Animation Widgets')
            ->model(ViewWidgetDataModel::class)
            ->permissions(
                read: 'view-widgets.read',
                create: 'view-widgets.create',
                modify: 'view-widgets.modify',
                remove: 'view-widgets.remove',
            )
            ->column(Column::make('name')->label('Name')->type('text'))
            ->headerAction(HeaderAction::make('pulse')->label('Pulse')->animation('pulse'))
            ->headerAction(HeaderAction::make('refresh')->label('Refresh')->wireClick('refresh')->animation('loading'))
            ->build();
    }
}

final class ActionAccessibilityTableDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Accessible Actions')
            ->model(ViewWidgetDataModel::class)
            ->permissions(read: '', create: '', modify: '', remove: '')
            ->column(Column::make('name')->label('Name'))
            ->customRowAction(new AccessibleRowAction)
            ->build();
    }
}

final class AccessibleRowAction implements ArchitectRowAction
{
    public function getKey(): string
    {
        return 'approve-row';
    }

    public function getLabel(): string
    {
        return 'Approve row';
    }

    public function icon(): ?string
    {
        return 'heroicon-m-check';
    }

    public function color(): string
    {
        return 'success';
    }

    public function confirm(): ?string
    {
        return null;
    }

    public function permissionNode(): ?string
    {
        return null;
    }

    public function isVisibleFor(array $row): bool
    {
        return ($row['name'] ?? null) === 'Target';
    }

    public function handle(int $id, ArchitectDataModel $dataModel): array
    {
        $dataModel->modify($id, ['internal_ref' => 'approved']);

        return ['success' => true, 'message' => 'Approved.'];
    }
}
