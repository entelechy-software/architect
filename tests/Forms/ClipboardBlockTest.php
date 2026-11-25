<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\DateField;
use Entelechy\Architect\Forms\Fields\PasswordStrengthField;
use Entelechy\Architect\Forms\Fields\Repeater;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\Fields\TextareaField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class ClipboardBlockTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    /** @param  object|array<int, object>  $field */
    private function html(object|array $field): string
    {
        ClipboardFormDefinition::$field = $field;

        return Livewire::test(FormEngine::class, ['definitionClass' => ClipboardFormDefinition::class])->html();
    }

    public function test_nothing_is_blocked_by_default(): void
    {
        $field = TextField::make('a');

        $this->assertFalse($field->isCopyBlocked());
        $this->assertFalse($field->isPasteBlocked());

        $html = $this->html($field);
        $this->assertStringNotContainsString('data-block-copy', $html);
        $this->assertStringNotContainsString('data-block-paste', $html);
    }

    public function test_the_two_flags_are_independent_and_can_be_turned_off_again(): void
    {
        $copy = TextField::make('a')->blockCopy();
        $paste = TextField::make('a')->blockPaste();

        $this->assertTrue($copy->isCopyBlocked());
        $this->assertFalse($copy->isPasteBlocked());
        $this->assertTrue($paste->isPasteBlocked());
        $this->assertFalse($paste->isCopyBlocked());
        $this->assertFalse($copy->blockCopy(false)->isCopyBlocked());
        $this->assertFalse(TextField::make('a')->isCopyBlocked(), 'builders return clones');
    }

    public function test_a_closure_decides_from_other_field_values(): void
    {
        $field = TextField::make('confirm')->blockPaste(fn (callable $get) => $get('mode') === 'strict')->blockCopy(fn (callable $get) => $get('mode') === 'strict');

        $this->assertTrue($field->isPasteBlocked(fn (string $f) => $f === 'mode' ? 'strict' : null));
        $this->assertFalse($field->isPasteBlocked(fn (string $f) => 'relaxed'));
        $this->assertTrue($field->isCopyBlocked(fn (string $f) => 'strict'));
        $this->assertFalse($field->isPasteBlocked(), 'without a resolver the closure sees no values');
    }

    public function test_the_engine_re_evaluates_the_condition_when_the_controlling_field_changes(): void
    {
        ClipboardFormDefinition::$field = [
            SelectField::make('mode')->options(['relaxed' => 'Relaxed', 'strict' => 'Strict'])->default('relaxed'),
            TextField::make('confirm')->blockPaste(fn (callable $get) => $get('mode') === 'strict'),
        ];

        Livewire::test(FormEngine::class, ['definitionClass' => ClipboardFormDefinition::class])
            ->assertDontSeeHtml('data-block-paste')
            ->set('formData.mode', 'strict')
            ->assertSeeHtml('data-block-paste')
            ->set('formData.mode', 'relaxed')
            ->assertDontSeeHtml('data-block-paste');
    }

    public function test_the_wrapper_is_marked_so_the_browser_guards_can_find_it(): void
    {
        $this->assertMatchesRegularExpression('/<div\s+data-block-copy>/', $this->html(TextField::make('a')->blockCopy()));
        $this->assertMatchesRegularExpression('/<div\s+data-block-paste>/', $this->html(TextField::make('a')->blockPaste()));

        $both = $this->html(PasswordStrengthField::make('a')->blockCopy()->blockPaste());
        $this->assertStringContainsString('data-block-copy data-block-paste', $both);
    }

    public function test_it_works_on_any_kind_of_input(): void
    {
        foreach ([TextField::make('a'), TextareaField::make('a'), DateField::make('a'), SelectField::make('a')->options(['x' => 'X']), PasswordStrengthField::make('a')] as $field) {
            $this->assertStringContainsString('data-block-paste', $this->html($field->blockPaste()), $field::class);
        }
    }

    public function test_a_disabled_field_keeps_the_markers_on_its_fieldset(): void
    {
        $html = $this->html(TextField::make('a')->blockCopy()->disabled());

        $this->assertMatchesRegularExpression('/<fieldset disabled[^>]*data-block-copy/', $html);
    }

    public function test_sub_fields_inside_repeater_rows_are_marked_too(): void
    {
        $html = $this->html(Repeater::make('rows')->structure([
            TextField::make('email')->blockPaste(),
            TextField::make('plain'),
        ]));

        $this->assertSame(1, substr_count($html, 'data-block-paste'));
    }
}

final class ClipboardFormDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('clip')->structure(is_array(self::$field) ? self::$field : [self::$field])->saveUsing(fn (array $data) => null)->build();
    }
}
