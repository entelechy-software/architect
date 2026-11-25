<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\Block;
use Entelechy\Architect\Forms\Fields\BlockEditor;
use Entelechy\Architect\Forms\Fields\Builder;
use Entelechy\Architect\Forms\Fields\CheckboxField;
use Entelechy\Architect\Forms\Fields\CheckboxList;
use Entelechy\Architect\Forms\Fields\ColorPicker;
use Entelechy\Architect\Forms\Fields\CurrencyField;
use Entelechy\Architect\Forms\Fields\DateField;
use Entelechy\Architect\Forms\Fields\DateTimeField;
use Entelechy\Architect\Forms\Fields\Hidden;
use Entelechy\Architect\Forms\Fields\IntegerField;
use Entelechy\Architect\Forms\Fields\MultiSelectField;
use Entelechy\Architect\Forms\Fields\Repeater;
use Entelechy\Architect\Forms\Fields\RichEditor;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\Fields\TagsInput;
use Entelechy\Architect\Forms\Fields\TextareaField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\Fields\TimezoneField;
use Entelechy\Architect\Forms\Fields\Toggle;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class NestedRowValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        NestedRowFormDefinition::$saved = null;
    }

    private function repeater(): Repeater
    {
        return Repeater::make('items')->structure([
            TextField::make('name')->label('Item name')->required(),
            TextField::make('code')->maxLength(3),
        ]);
    }

    private function builder(string $class = Builder::class): Builder
    {
        return $class::make('content')->blocks([
            Block::make('heading')->structure([TextField::make('text')->label('Heading text')->required()]),
            Block::make('image')->structure([TextField::make('url')->label('Image URL')->required()]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    private function errorKeys(Repeater|Builder $field, array $data): array
    {
        NestedRowFormDefinition::$field = $field;
        $component = Livewire::test(FormEngine::class, ['definitionClass' => NestedRowFormDefinition::class]);

        foreach ($data as $key => $value) {
            $component->set("formData.{$key}", $value);
        }

        $component->call('submit');

        return array_keys($component->errors()->toArray());
    }

    public function test_repeater_rows_are_validated_with_their_sub_field_rules(): void
    {
        $keys = $this->errorKeys($this->repeater(), ['items' => [['name' => 'ok', 'code' => 'abc'], ['name' => '', 'code' => 'toolong']]]);

        $this->assertSame(['formData.items.1.name', 'formData.items.1.code'], $keys);
    }

    public function test_valid_repeater_rows_save(): void
    {
        $this->assertSame([], $this->errorKeys($this->repeater(), ['items' => [['name' => 'a', 'code' => 'b']]]));
        $this->assertSame([['name' => 'a', 'code' => 'b']], NestedRowFormDefinition::$saved['items'] ?? null);
    }

    public function test_repeater_errors_name_the_field_and_row(): void
    {
        NestedRowFormDefinition::$field = $this->repeater();
        $component = Livewire::test(FormEngine::class, ['definitionClass' => NestedRowFormDefinition::class])
            ->set('formData.items', [['name' => 'ok'], ['name' => '']])
            ->call('submit');

        $this->assertSame('The Item name (Items row 2) field is required.', $component->errors()->first('formData.items.1.name'));
    }

    public function test_errors_in_a_nested_repeater_name_the_nested_row(): void
    {
        $outer = Repeater::make('groups')->label('Groups')->structure([
            Repeater::make('parts')->label('Parts')->structure([TextField::make('sku')->label('SKU')->required()]),
        ]);

        NestedRowFormDefinition::$field = $outer;
        $component = Livewire::test(FormEngine::class, ['definitionClass' => NestedRowFormDefinition::class])
            ->set('formData.groups', [['parts' => [['sku' => 'ok']]], ['parts' => [['sku' => 'ok'], ['sku' => '']]]])
            ->call('submit');

        $this->assertSame(['formData.groups.1.parts.1.sku'], array_keys($component->errors()->toArray()));
        $this->assertSame('The SKU (Parts row 2) field is required.', $component->errors()->first('formData.groups.1.parts.1.sku'));
    }

    public function test_row_errors_are_rendered_under_the_field(): void
    {
        foreach ([$this->repeater(), $this->builder(), $this->builder(BlockEditor::class)] as $field) {
            NestedRowFormDefinition::$field = $field;
            $rows = $field instanceof Repeater ? [['name' => '']] : [['__type' => 'heading', 'text' => '']];

            Livewire::test(FormEngine::class, ['definitionClass' => NestedRowFormDefinition::class])
                ->set('formData.'.$field->getName(), $rows)
                ->call('submit')
                ->assertSeeHtml('<li>The '.($field instanceof Repeater ? 'Item name (Items' : 'Heading text (Content').' row 1) field is required.</li>');
        }
    }

    public function test_row_sub_fields_render_a_control_matching_their_type(): void
    {
        $repeater = Repeater::make('lines')->structure([
            TextField::make('note')->maxLength(20),
            TextareaField::make('details'),
            IntegerField::make('qty')->min(1)->max(9),
            CurrencyField::make('price'),
            CheckboxField::make('taxable'),
            Toggle::make('gift'),
            SelectField::make('size')->options(['s' => 'Small', 'm' => 'Medium']),
        ]);

        NestedRowFormDefinition::$field = $repeater;
        $component = Livewire::test(FormEngine::class, ['definitionClass' => NestedRowFormDefinition::class]);

        $component
            ->assertSeeHtml('<input type="text" class="arch-input" x-model="row[&#039;note&#039;]"')
            ->assertSeeHtml('maxlength="20"')
            ->assertSeeHtml('<textarea class="arch-textarea"')
            ->assertSeeHtml('type="number"')
            ->assertSeeHtml('x-model.number="row[&#039;qty&#039;]"')
            ->assertSeeHtml('min="1"')
            ->assertSeeHtml('max="9"')
            ->assertSeeHtml('x-model.number="row[&#039;price&#039;]"')
            ->assertSeeHtml('<input type="checkbox" class="arch-checkbox__input" x-model="row[&#039;taxable&#039;]">')
            ->assertSeeHtml('x-model="row[&#039;gift&#039;]"')
            ->assertSeeHtml('<select class="arch-input" x-model="row[&#039;size&#039;]"')
            ->assertSeeHtml('<option value="m">Medium</option>');
    }

    public function test_row_sub_fields_of_other_types_render_matching_controls(): void
    {
        $repeater = Repeater::make('lines')->structure([
            DateField::make('due'),
            DateTimeField::make('at'),
            MultiSelectField::make('flags')->options(['a' => 'Alpha', 'b' => 'Beta']),
            CheckboxList::make('perks')->options(['x' => 'Ex', 'y' => 'Why']),
            TagsInput::make('tags'),
            ColorPicker::make('colour'),
            TimezoneField::make('zone'),
            RichEditor::make('remark'),
            Hidden::make('ref'),
        ]);

        $this->assertSame(
            ['due' => null, 'at' => null, 'flags' => [], 'perks' => [], 'tags' => [], 'colour' => null, 'zone' => null, 'remark' => null, 'ref' => null],
            $repeater->getRowDefaults(),
        );

        NestedRowFormDefinition::$field = $repeater;
        Livewire::test(FormEngine::class, ['definitionClass' => NestedRowFormDefinition::class])
            ->assertSeeHtml('placeholder="dd/mm/yyyy"')
            ->assertSeeHtml('placeholder="dd/mm/yyyy hh:mm"')
            ->assertSeeHtml('<select multiple class="arch-input" x-model="row[&#039;flags&#039;]"')
            ->assertSeeHtml('<input type="checkbox" class="arch-checkbox__input" value="y" x-model="row[&#039;perks&#039;]">')
            ->assertSeeHtml('<input type="color" class="arch-input" x-model="row[&#039;colour&#039;]">')
            ->assertSeeHtml('<option value="Europe/London">Europe/London</option>')
            ->assertSeeHtml('<textarea class="arch-textarea" rows="4" x-model="row[&#039;remark&#039;]"')
            ->assertDontSeeHtml('row[&#039;ref&#039;]')
            ->assertSeeHtml('@change="row[&#039;tags&#039;] = $event.target.value.split');
    }

    public function test_a_repeater_nested_in_a_row_renders_its_own_rows_and_controls(): void
    {
        $outer = Repeater::make('groups')->structure([
            TextField::make('title'),
            Repeater::make('items')->label('Group items')->addButtonLabel('Add part')->structure([
                TextField::make('sku'),
                Repeater::make('notes')->structure([TextField::make('text')]),
            ]),
        ]);

        $this->assertSame(['title' => null, 'items' => []], $outer->getRowDefaults());

        NestedRowFormDefinition::$field = $outer;
        Livewire::test(FormEngine::class, ['definitionClass' => NestedRowFormDefinition::class])
            ->assertSeeHtml('x-data="architectRowRepeater({')
            ->assertSeeHtml('row: row,')
            ->assertSeeHtml('<template x-for="(row1, index1) in items" :key="index1">')
            ->assertSeeHtml('x-model="row1[&#039;sku&#039;]"')
            ->assertSeeHtml('row: row1,')
            ->assertSeeHtml('<template x-for="(row2, index2) in items" :key="index2">')
            ->assertSeeHtml('x-model="row2[&#039;text&#039;]"')
            ->assertSee('Add part');
    }

    public function test_new_repeater_rows_start_with_every_sub_field_key(): void
    {
        $repeater = Repeater::make('lines')->structure([
            TextField::make('note'),
            IntegerField::make('qty')->default(1),
            CheckboxField::make('taxable'),
            Toggle::make('gift'),
        ]);

        $this->assertSame(['note' => null, 'qty' => 1, 'taxable' => false, 'gift' => false], $repeater->getRowDefaults());

        NestedRowFormDefinition::$field = $repeater;
        Livewire::test(FormEngine::class, ['definitionClass' => NestedRowFormDefinition::class])
            ->assertSeeHtml('rowDefaults: JSON.parse(');
    }

    public function test_a_row_that_is_not_an_array_is_rejected(): void
    {
        $this->assertContains('formData.items.0', $this->errorKeys($this->repeater(), ['items' => ['text']]));
    }

    public function test_builder_rows_are_validated_against_their_own_block_only(): void
    {
        $keys = $this->errorKeys($this->builder(), ['content' => [
            ['__type' => 'heading', 'text' => ''],
            ['__type' => 'image', 'url' => 'https://example.test/a.png'],
            ['__type' => 'image', 'url' => ''],
        ]]);

        $this->assertSame(['formData.content.0.text', 'formData.content.2.url'], $keys);
    }

    public function test_builder_rows_must_name_a_declared_block(): void
    {
        $this->assertSame(['formData.content.0.__type'], $this->errorKeys($this->builder(), ['content' => [['__type' => 'script', 'html' => '<b>']]]));
        $this->assertSame(['formData.content.0.__type'], $this->errorKeys($this->builder(), ['content' => [['text' => 'no type']]]));
    }

    public function test_block_editor_rows_are_validated_like_a_builder(): void
    {
        $this->assertSame(['formData.content.0.text'], $this->errorKeys($this->builder(BlockEditor::class), ['content' => [['__type' => 'heading', 'text' => '']]]));
    }

    public function test_nested_repeaters_inside_a_repeater_are_validated(): void
    {
        $outer = Repeater::make('items')->structure([
            TextField::make('name')->required(),
            Repeater::make('parts')->structure([TextField::make('sku')->required()]),
        ]);

        $keys = $this->errorKeys($outer, ['items' => [['name' => 'a', 'parts' => [['sku' => 'x'], ['sku' => '']]]]]);

        $this->assertSame(['formData.items.0.parts.1.sku'], $keys);
    }

    public function test_an_empty_repeater_with_required_sub_fields_is_valid(): void
    {
        $this->assertSame([], $this->errorKeys($this->repeater(), ['items' => []]));
    }
}

final class NestedRowFormDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('nested-rows')->structure([self::$field])->saveUsing(function (array $data): void {
            self::$saved = $data;
        })->build();
    }
}
