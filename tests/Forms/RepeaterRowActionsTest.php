<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\Block;
use Entelechy\Architect\Forms\Fields\Builder;
use Entelechy\Architect\Forms\Fields\Repeater;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class RepeaterRowActionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    private function html(object $field): string
    {
        RowActionsFormDefinition::$field = $field;

        return Livewire::test(FormEngine::class, ['definitionClass' => RowActionsFormDefinition::class])->html();
    }

    public function test_rows_can_be_reordered_and_duplicated_by_default(): void
    {
        $repeater = Repeater::make('contacts');

        $this->assertTrue($repeater->isReorderable());
        $this->assertTrue($repeater->isDuplicable());
        $this->assertNull($repeater->getItemLabel());
    }

    public function test_the_options_are_immutable_and_chainable(): void
    {
        $base = Repeater::make('contacts');
        $configured = $base->reorderable(false)->duplicable(false)->itemLabel('Contact {n}');

        $this->assertFalse($configured->isReorderable());
        $this->assertFalse($configured->isDuplicable());
        $this->assertSame('Contact {n}', $configured->getItemLabel());
        $this->assertTrue($base->isReorderable(), 'the original must not change');
    }

    public function test_the_row_buttons_render_with_labels_and_the_alpine_options(): void
    {
        $html = $this->html(Repeater::make('contacts')->itemLabel('Contact {n}')->structure([TextField::make('name')]));

        $this->assertStringContainsString('data-action="up"', $html);
        $this->assertStringContainsString('data-action="down"', $html);
        $this->assertStringContainsString('data-action="duplicate"', $html);
        $this->assertStringContainsString('data-action="remove"', $html);
        $this->assertStringContainsString('aria-label="Move up"', $html);
        $this->assertStringContainsString('rowLabel(row, index)', $html);
        $this->assertStringContainsString('Contact {n}', $html);
        $this->assertStringContainsString('canAdd()', $html);
    }

    public function test_disabled_actions_are_left_out_of_the_markup(): void
    {
        $html = $this->html(Repeater::make('contacts')->reorderable(false)->duplicable(false)->structure([TextField::make('name')]));

        $this->assertStringNotContainsString('data-action="up"', $html);
        $this->assertStringNotContainsString('data-action="duplicate"', $html);
        $this->assertStringContainsString('data-action="remove"', $html);
        $this->assertStringNotContainsString('arch-repeater__row-title', $html);
    }

    public function test_nested_repeaters_get_the_same_row_actions(): void
    {
        $html = $this->html(Repeater::make('orders')->structure([
            Repeater::make('lines')->itemLabel('Line {n}')->structure([TextField::make('sku')]),
        ]));

        $this->assertStringContainsString('rowLabel(row1, index1)', $html);
        $this->assertStringContainsString('move(index1, -1)', $html);
    }

    public function test_builder_blocks_can_be_reordered_and_duplicated(): void
    {
        $html = $this->html(Builder::make('content')->blocks([
            Block::make('paragraph')->label('Paragraph')->structure([TextField::make('text')]),
        ]));

        $this->assertStringContainsString('data-action="up"', $html);
        $this->assertStringContainsString('data-action="duplicate"', $html);
    }
}

final class RowActionsFormDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('row-actions')->structure([self::$field])->build();
    }
}
