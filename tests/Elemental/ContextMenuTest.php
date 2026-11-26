<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Elemental\ContextMenu;
use Entelechy\Architect\Table\AbstractEloquentDataModel;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Livewire\Livewire;

class ContextMenuTest extends TestCase
{
    public function test_a_menu_has_a_safe_name(): void
    {
        $this->assertSame('file', Architect::contextMenu('file')->getName());

        $this->expectException(InvalidArgumentException::class);
        ContextMenu::make('has space"');
    }

    public function test_items_are_listed_in_order_with_defaults_left_out(): void
    {
        $menu = Architect::contextMenu('file')
            ->item('Open', href: '/files/1')
            ->item('Rename', event: 'file:rename', icon: 'fas fa-pen', shortcut: 'F2')
            ->item('Delete', event: 'file:delete', color: 'danger', disabled: true);

        $this->assertSame([
            ['key' => 'open', 'label' => 'Open', 'href' => '/files/1'],
            ['key' => 'rename', 'label' => 'Rename', 'event' => 'file:rename', 'icon' => 'fas fa-pen', 'shortcut' => 'F2'],
            ['key' => 'delete', 'label' => 'Delete', 'event' => 'file:delete', 'color' => 'danger', 'disabled' => true],
        ], $menu->toArray());
    }

    public function test_the_builder_is_immutable(): void
    {
        $base = Architect::contextMenu('m');
        $with = $base->item('A', event: 'a');

        $this->assertSame([], $base->toArray());
        $this->assertCount(1, $with->toArray());
    }

    public function test_an_item_can_have_one_action_at_most(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('only one of');
        Architect::contextMenu('m')->item('X', href: '/x', event: 'x');
    }

    public function test_invalid_items_are_rejected(): void
    {
        foreach ([
            fn () => Architect::contextMenu('m')->item(' '),
            fn () => Architect::contextMenu('m')->item('X', color: 'purple'),
            fn () => Architect::contextMenu('m')->item('X', event: 'has space'),
            fn () => Architect::contextMenu('m')->item('X', event: 'a"b'),
            fn () => Architect::contextMenu('m')->item('X', wire: 'not-a-method'),
            fn () => Architect::contextMenu('m')->item('X', wire: '1abc'),
            fn () => Architect::contextMenu('m')->item('X', icon: 'fas" onclick="x'),
            fn () => Architect::contextMenu('m')->item('???'),
            fn () => Architect::contextMenu('m')->item('X', key: 'bad key'),
            fn () => Architect::contextMenu('m')->item('A', event: 'a')->item('A', event: 'b'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_unsafe_hrefs_are_refused_and_safe_ones_accepted(): void
    {
        foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', ' javascript:x', 'data:text/html,x', 'vbscript:x', '//evil.example/x', '', 'java	script:x'] as $href) {
            $this->assertFalse(ContextMenu::isSafeHref($href), var_export($href, true));
        }

        foreach (['/files/1', 'files/1', '#top', '?page=2', './x', '../x', 'https://example.com/a?b=c', 'HTTP://example.com', 'mailto:a@b.c', 'tel:+123'] as $href) {
            $this->assertTrue(ContextMenu::isSafeHref($href), $href);
            Architect::contextMenu('m')->item('X', href: $href);
        }

        $this->expectException(InvalidArgumentException::class);
        Architect::contextMenu('m')->item('X', href: 'javascript:alert(1)');
    }

    public function test_invisible_items_are_left_out_entirely(): void
    {
        $menu = Architect::contextMenu('m')->item('Open', event: 'o')->item('Delete', event: 'd', visible: false);

        $this->assertSame(['open'], array_column($menu->toArray(), 'key'));
    }

    public function test_separators_never_lead_trail_or_double_up(): void
    {
        $menu = Architect::contextMenu('m')
            ->separator()
            ->item('A', event: 'a')
            ->separator()
            ->separator()
            ->item('B', event: 'b', visible: false)
            ->separator()
            ->item('C', event: 'c')
            ->separator();

        $this->assertSame([['key' => 'a', 'label' => 'A', 'event' => 'a'], ['separator' => true], ['key' => 'c', 'label' => 'C', 'event' => 'c']], $menu->toArray());
    }

    public function test_it_can_be_rebuilt_from_arrays(): void
    {
        $menu = ContextMenu::fromArray('m', [
            ['label' => 'Open', 'href' => '/x'],
            ['separator' => true],
            ['label' => 'Delete', 'event' => 'del', 'color' => 'danger', 'visible' => false],
            ['label' => 'Rename', 'wire' => 'rename'],
        ]);

        $this->assertSame(['open', null, 'rename'], array_map(fn ($i) => $i['key'] ?? null, $menu->toArray()));
        $this->assertSame($menu->toArray(), ContextMenu::fromArray('m', $menu->toArray())->toArray());
    }

    public function test_arrays_with_typos_or_missing_labels_are_rejected(): void
    {
        foreach ([
            [['label' => 'X', 'hrefs' => '/x']],
            [['href' => '/x']],
            ['not an array'],
            [['label' => 5]],
        ] as $items) {
            try {
                ContextMenu::fromArray('m', $items);
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_component_attaches_the_menu_to_its_slot(): void
    {
        $menu = Architect::contextMenu('file')->item('Open', href: '/f')->item('Delete', event: 'file:delete', color: 'danger');

        $html = Blade::render('<x-architect::context-menu :menu="$menu" selector="[data-file]" class="files"><div data-file data-context=\'{"id":4}\'>report.pdf</div></x-architect::context-menu>', ['menu' => $menu]);

        $this->assertStringContainsString('x-data="architectContextMenu(', $html);
        $this->assertStringContainsString('class="arch-context-host files"', $html);
        $this->assertStringContainsString('report.pdf', $html);
        $this->assertStringContainsString('[data-file]', $html);
        $this->assertStringContainsString('file:delete', $html);
        $this->assertStringContainsString('data-context=', $html);
    }

    public function test_the_component_accepts_plain_items_and_validates_them(): void
    {
        $html = Blade::render('<x-architect::context-menu name="rows" :items="[[\'label\' => \'Edit\', \'event\' => \'row:edit\']]">x</x-architect::context-menu>');

        $this->assertStringContainsString('row:edit', $html);

        $this->expectException(\Throwable::class);
        Blade::render('<x-architect::context-menu :items="[[\'label\' => \'Bad\', \'href\' => \'javascript:alert(1)\']]">x</x-architect::context-menu>');
    }

    public function test_the_component_escapes_everything_it_prints(): void
    {
        $menu = Architect::contextMenu('m')->item('<script>alert(1)</script>', event: 'x');

        $html = Blade::render('<x-architect::context-menu :menu="$menu" selector=\'x"><script>alert(2)</script>\'>x</x-architect::context-menu>', ['menu' => $menu]);

        $this->assertStringNotContainsString('<script>alert', $html);
    }

    public function test_the_wrapper_tag_is_restricted(): void
    {
        $menu = Architect::contextMenu('m')->item('A', event: 'a');

        $this->assertStringContainsString('<tbody ', Blade::render('<x-architect::context-menu :menu="$menu" tag="tbody">x</x-architect::context-menu>', ['menu' => $menu]));
        $this->assertStringContainsString('<div ', Blade::render('<x-architect::context-menu :menu="$menu" tag="script">x</x-architect::context-menu>', ['menu' => $menu]));
    }

    public function test_a_menu_can_be_built_from_the_facade_helper_in_a_view(): void
    {
        $this->assertInstanceOf(ContextMenu::class, Architect::contextMenu('x'));
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        Schema::create('ctx_widgets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
    }

    public function test_a_table_can_open_its_row_actions_as_a_menu(): void
    {
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $with = Livewire::test(Engine::class, ['definitionClass' => CtxMenuTableDefinition::class])->html();
        $without = Livewire::test(Engine::class, ['definitionClass' => CtxPlainTableDefinition::class])->html();

        $this->assertStringContainsString('architectContextMenu({ name:', $with);
        $this->assertStringContainsString("selector: 'tr[data-row-id]'", $with);
        $this->assertStringContainsString("mirror: '.arch-row-actions'", $with);
        $this->assertStringNotContainsString('architectContextMenu', $without);
        $this->assertStringNotContainsString('data-row-id', $without);
    }

    public function test_row_context_menu_is_off_by_default_and_immutable(): void
    {
        $base = TableBuilder::make()->model(CtxWidgetDataModel::class)->permissions(read: 'w.read', create: 'w.create', modify: 'w.modify', remove: 'w.remove');

        $this->assertFalse($base->build()->rowContextMenu);
        $this->assertTrue($base->rowContextMenu()->build()->rowContextMenu);
        $this->assertFalse($base->rowContextMenu()->rowContextMenu(false)->build()->rowContextMenu);
    }
}

final class CtxWidgetModel extends Model
{
    protected $table = 'ctx_widgets';

    protected $guarded = [];
}

final class CtxWidgetDataModel extends AbstractEloquentDataModel
{
    public function modelClass(): string
    {
        return CtxWidgetModel::class;
    }
}

final class CtxMenuTableDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Widgets')
            ->model(CtxWidgetDataModel::class)
            ->permissions(read: 'w.read', create: 'w.create', modify: 'w.modify', remove: 'w.remove')
            ->column(Column::make('name')->label('Name')->type('text'))
            ->viewable()
            ->rowContextMenu()
            ->build();
    }
}

final class CtxPlainTableDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Widgets')
            ->model(CtxWidgetDataModel::class)
            ->permissions(read: 'w.read', create: 'w.create', modify: 'w.modify', remove: 'w.remove')
            ->column(Column::make('name')->label('Name')->type('text'))
            ->viewable()
            ->build();
    }
}
