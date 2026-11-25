<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\ButtonGroupField;
use Entelechy\Architect\Forms\Fields\DualListboxField;
use Entelechy\Architect\Forms\Fields\MultiSelectField;
use Entelechy\Architect\Forms\Fields\Radio;
use Entelechy\Architect\Forms\Fields\SegmentedControlField;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Validation\Rule;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

class OptionValueValidationTest extends TestCase
{
    /** @var array<string, string> */
    private const OPTIONS = ['Smith, John' => 'John Smith', 'Smith' => 'A Smith', 'say "hi"' => 'Quote', 'plain' => 'Plain'];

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    public function test_value_list_quotes_only_values_that_need_it(): void
    {
        $this->assertSame('a,b,3', Rule::valueList(['a', 'b', 3]));
        $this->assertSame('"Smith, John",Smith', Rule::valueList(['Smith, John', 'Smith']));
        $this->assertSame('"say ""hi"""', Rule::valueList(['say "hi"']));
        $this->assertSame('in:"a,b"', Rule::in(['a,b'])->compile());
        $this->assertSame('not_in:"a,b",c', Rule::notIn(['a,b', 'c'])->compile());
    }

    /**
     * @return array<string, array{0: class-string, 1: bool}>
     */
    public static function choiceFields(): array
    {
        return [
            'select' => [SelectField::class, false],
            'radio' => [Radio::class, false],
            'button group' => [ButtonGroupField::class, false],
            'segmented control' => [SegmentedControlField::class, false],
            'multi select' => [MultiSelectField::class, true],
            'dual listbox' => [DualListboxField::class, true],
        ];
    }

    /**
     * @param  class-string  $class
     *
     * @dataProvider choiceFields
     */
    #[DataProvider('choiceFields')]
    public function test_options_whose_values_contain_commas_validate_correctly(string $class, bool $multiple): void
    {
        CommaOptionFormDefinition::$field = $class::make('choice')->options(self::OPTIONS);
        $wrap = static fn (string $value): string|array => $multiple ? [$value] : $value;

        $errors = function (string $value) use ($wrap): array {
            $component = Livewire::test(FormEngine::class, ['definitionClass' => CommaOptionFormDefinition::class])
                ->set('formData.choice', $wrap($value))
                ->call('submit');

            return array_keys($component->errors()->toArray());
        };

        $this->assertSame([], $errors('Smith, John'), 'a listed value containing a comma is accepted');
        $this->assertSame([], $errors('say "hi"'), 'a listed value containing quotes is accepted');
        $this->assertSame([], $errors('plain'));
        $this->assertNotSame([], $errors('John'), 'a fragment of a comma value is rejected');
        $this->assertNotSame([], $errors('not listed'));
    }
}

final class CommaOptionFormDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('comma-options')->structure([self::$field])->saveUsing(fn (array $data) => null)->build();
    }
}
