<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\Block;
use Entelechy\Architect\Forms\Fields\Builder;
use Entelechy\Architect\Forms\Fields\Repeater;
use Entelechy\Architect\Forms\Fields\RichEditor;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class RowSanitisationTest extends TestCase
{
    private const HOSTILE = '<p onclick="x()">Hi</p><script>alert(1)</script><a href="javascript:alert(1)">go</a>';

    private const CLEAN = '<p>Hi</p><a>go</a>';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        RowFormDefinition::$saved = null;
        $this->app->bind(PermissionResolver::class, fn () => new class implements PermissionResolver
        {
            public function can(?Authenticatable $user, string $node): bool
            {
                return $node !== 'hr.view_salary';
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return true;
            }
        });
    }

    private function engine(Repeater|Builder $field, array $fill = [])
    {
        RowFormDefinition::$field = $field;
        RowFormDefinition::$fill = $fill;

        return Livewire::test(FormEngine::class, ['definitionClass' => RowFormDefinition::class]);
    }

    private function repeater(): Repeater
    {
        return Repeater::make('people')->structure([
            TextField::make('name'),
            TextField::make('salary')->permission('hr.view_salary'),
            RichEditor::make('bio'),
        ]);
    }

    public function test_rich_text_inside_repeater_rows_is_sanitised_on_submit(): void
    {
        $this->engine($this->repeater())
            ->set('formData.people', [['name' => 'Ann', 'bio' => self::HOSTILE]])
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame([['name' => 'Ann', 'bio' => self::CLEAN]], RowFormDefinition::$saved['people'] ?? null);
    }

    public function test_a_denied_sub_field_in_a_submitted_row_is_dropped(): void
    {
        $this->engine($this->repeater())
            ->set('formData.people', [['name' => 'Ann', 'salary' => '999999']])
            ->call('submit');

        $this->assertSame([['name' => 'Ann']], RowFormDefinition::$saved['people'] ?? null);
    }

    public function test_denied_sub_field_values_never_reach_the_browser(): void
    {
        $html = $this->engine($this->repeater(), ['people' => [['id' => 7, 'name' => 'Ann', 'salary' => 'SALARY-123456']]])->html();

        $this->assertStringContainsString('Ann', $html);
        $this->assertStringNotContainsString('SALARY-123456', $html);
    }

    public function test_unrelated_keys_such_as_a_record_id_are_preserved(): void
    {
        $this->engine($this->repeater(), ['people' => [['id' => 7, 'name' => 'Ann', 'salary' => 'x']]])->call('submit');

        $this->assertSame([['id' => 7, 'name' => 'Ann']], RowFormDefinition::$saved['people'] ?? null);
    }

    public function test_builder_rows_are_cleaned_against_their_own_block(): void
    {
        $builder = Builder::make('content')->blocks([
            Block::make('text')->structure([RichEditor::make('html')]),
            Block::make('pay')->structure([TextField::make('amount')->permission('hr.view_salary')]),
        ]);

        $this->engine($builder)
            ->set('formData.content', [
                ['__type' => 'text', 'html' => self::HOSTILE],
                ['__type' => 'pay', 'amount' => '100'],
            ])
            ->call('submit');

        $this->assertSame(
            [['__type' => 'text', 'html' => self::CLEAN], ['__type' => 'pay']],
            RowFormDefinition::$saved['content'] ?? null,
        );
    }

    public function test_nested_repeaters_are_cleaned_recursively(): void
    {
        $outer = Repeater::make('groups')->structure([
            TextField::make('title'),
            Repeater::make('items')->structure([RichEditor::make('note'), TextField::make('salary')->permission('hr.view_salary')]),
        ]);

        $this->engine($outer)
            ->set('formData.groups', [['title' => 'G', 'items' => [['note' => self::HOSTILE, 'salary' => '1']]]])
            ->call('submit');

        $this->assertSame([['title' => 'G', 'items' => [['note' => self::CLEAN]]]], RowFormDefinition::$saved['groups'] ?? null);
    }

    public function test_malformed_rows_are_left_for_validation_to_reject(): void
    {
        $this->engine($this->repeater())
            ->set('formData.people', ['not a row'])
            ->call('submit')
            ->assertHasErrors(['formData.people.0']);
    }
}

final class RowFormDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    /** @var array<string, mixed> */
    public static array $fill = [];

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        $builder = FormBuilder::make('rows')->structure([self::$field])->saveUsing(function (array $data): void {
            self::$saved = $data;
        });

        return (self::$fill !== [] ? $builder->fill(self::$fill) : $builder)->build();
    }
}
